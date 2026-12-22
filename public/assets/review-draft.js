import {state as S,api} from './ui.js'
import {privateDetails,uncoveredDetails} from './pdf-mask-hints.js'

// Le PDF reste sur le poste. La clé de reprise dépend des octets du fichier,
// pas de l'empreinte déjà fournie au contrôle des doublons.
const bytes=value=>new TextEncoder().encode(value)
const digest=async value=>[...new Uint8Array(await crypto.subtle.digest('SHA-256',bytes(value)))]
 .map(n=>n.toString(16).padStart(2,'0')).join('')
async function codec(file,context){
 const material=await crypto.subtle.importKey('raw',await file.arrayBuffer(),'HKDF',false,['deriveKey'])
 const key=await crypto.subtle.deriveKey({name:'HKDF',hash:'SHA-256',salt:bytes('Copro Finance · relecture PDF'),info:bytes(context)},
  material,{name:'AES-GCM',length:256},false,['encrypt','decrypt'])
 return cipherFor(key,context)
}
function cipherFor(key,context){
 const options=iv=>({name:'AES-GCM',iv,additionalData:bytes(context)})
 return {
  async seal(text){
   const iv=crypto.getRandomValues(new Uint8Array(12))
   const data=new Uint8Array(await crypto.subtle.encrypt(options(iv),key,bytes(text)))
   let binary=String.fromCharCode(...iv)
   for(let i=0;i<data.length;i+=8192)binary+=String.fromCharCode(...data.subarray(i,i+8192))
   return btoa(binary)
  },
  async read(sealed){
   const data=Uint8Array.from(atob(sealed),c=>c.charCodeAt(0))
   const text=await crypto.subtle.decrypt(options(data.subarray(0,12)),key,data.subarray(12))
   return JSON.parse(new TextDecoder().decode(text))
  }
 }
}

// La fiche affichée dans Documents est indépendante des masques. La clé de
// l’index personnel ne permet jamais d’ouvrir la relecture sans le fichier.
export const reviewSlot=(hash,source)=>source?digest(JSON.stringify([hash,source])):hash
async function summaryCodec(encoded,actor,year){
 if(!encoded)return null
 try{
  const raw=Uint8Array.from(atob(encoded),c=>c.charCodeAt(0))
  const key=await crypto.subtle.importKey('raw',raw,'AES-GCM',false,['encrypt','decrypt'])
  return slot=>cipherFor(key,JSON.stringify(['review-summary-1',actor,year,slot]))
 }catch{return null}
}
export async function listReviews(){
 const actor=S.data.user.id,year=S.id
 const {entries,summaryKey}=await api('documentReview',{op:'list'})
 const codec=await summaryCodec(summaryKey,actor,year)
 return Promise.all(entries.map(async({slot,updated,summary,source:legacySource})=>{
  const entry={slot,updated,source:legacySource}
  if(codec&&summary){
   try{
    const {name,count,page,checked,removed,source}=await codec(slot).read(summary)
    if(typeof name==='string'&&name.length>0&&name.length<=512&&
       [count,page,checked,removed].every(Number.isInteger)&&page>=1&&page<=count&&count<=1000&&
       checked>=0&&removed>=0&&checked+removed<=count&&
       (source===null||typeof source==='string'&&source.length>0&&source.length<=256)){
     entry.info={name,count,page,checked,removed}
     entry.source=source
    }
   }catch{/* Index ancien ou illisible. La reprise reste possible avec le PDF. */}
  }
  return entry
 }))
}

function refreshList(){
 document.querySelector('[data-review-list]')?.dispatchEvent(new Event('reviews-changed'))
}

// Les masques sont enregistrés sans texte lu, nom, aperçu, accord final
// ni autorisation d’apprentissage. Seule la fiche séparée porte le nom.
function signalData(w){
 return {code:w.code,fixed:w.fixed,requiresMask:w.requiresMask,ink:w.ink,other:w.other,zones:w.zones,targets:w.targets}
}
function snapshot(draft,count,alerts,stamp){
 const followup=[...draft.flagged].filter(([n,w])=>alerts.get(n)!==w).map(([n,w])=>[n,signalData(w)])
 return JSON.stringify({format:1,count,page:draft.page,stamp,followup,
  masks:[...draft.masks],frames:[...draft.candidates],remaining:[...draft.remaining],
  removed:[...draft.rejected],checked:[...draft.checked],ignored:[...draft.ignored],
  // Un faux positif validé à la main reste personnel. La réutilisation
  // d'une règle de la résidence exige de vérifier qu'elle est encore active.
  exceptions:[...draft.exceptions].filter(([n])=>!draft.decisions.get(n)?.rev)})
}
function verify(ok){
 if(!ok)throw Error('Relecture incompatible')
}
function rectangles(list){
 verify(Array.isArray(list))
 for(const zone of list){
  verify(Array.isArray(zone)&&zone.length===4&&zone.every(n=>Number.isFinite(n)&&n>=0&&n<=1)&&
   zone[0]<zone[2]&&zone[1]<zone[3])
 }
 return list
}

// Valider entièrement le point avant de modifier les choix de la fenêtre.
// Les alertes actuelles et les pages citées ont toujours priorité.
export function restoreReview(data,count,alerts,locked,stamp){
 const page=n=>Number.isInteger(n)&&n>0&&n<=count
 verify(data.format===1&&data.count===count&&page(data.page))
 function pages(values){
  verify(Array.isArray(values)&&values.length<=count&&values.every(page))
  return new Set(values)
 }
 function pairs(values){
  verify(Array.isArray(values)&&values.length<=count&&values.every(r=>Array.isArray(r)&&r.length===2&&page(r[0])))
  return new Map(values)
 }
 const masks=pairs(data.masks),candidates=pairs(data.frames),remaining=pages(data.remaining)
 const checked=pages(data.checked),rejected=pages(data.removed),ignored=pages(data.ignored)
 const previous=pairs(data.exceptions),exceptions=new Map(),flagged=new Map(alerts)
 for(const zones of masks.values())verify(rectangles(zones).length)
 for(const zones of candidates.values())rectangles(zones)
 verify(data.stamp&&typeof data.stamp==='object'&&!Array.isArray(data.stamp))
 let changed=false
 for(const [n,w] of pairs(data.followup)){
  if(alerts.get(n)?.fixed)continue
  verify(['postal','personal','recipient','signature','votes','attendance','form','representative','address','identity'].includes(w.code))
  if(w.zones)rectangles(w.zones)
  if(w.targets)rectangles(w.targets)
  const recipient=w.code==='recipient'||w.other==='recipient'
  // Une ancienne alerte OCR ne doit pas faire disparaître les repères
  // issus d'une nouvelle analyse du PDF d'origine.
  if(privateDetails(alerts.get(n))&&data.stamp[n]!==stamp[n]&&!['postal','personal'].includes(w.code))continue
  if(recipient&&w.fixed){
   rejected.delete(n)
   checked.delete(n)
   candidates.delete(n)
   if(masks.has(n))remaining.add(n)
   changed=true
  }
  flagged.set(n,{...signalData(w),fixed:['postal','personal'].includes(w.code),
   requiresMask:recipient||!!alerts.get(n)?.requiresMask||w.code==='attendance'||w.other==='attendance'||!!w.requiresMask,
   message:recipient?'Vérifiez le destinataire et masquez l’adresse encore visible.':'Nouvelle alerte lors de la lecture de la copie. Vérifiez la page entière.'})
 }
 for(let n=1;n<=count;n++){
  const warning=flagged.get(n)
  if(locked.has(n))rejected.delete(n)
  if(data.stamp[n]!==stamp[n]){
   changed=true
   checked.delete(n)
   candidates.delete(n)
   if(privateDetails(warning))rejected.delete(n)
   if(warning&&masks.has(n))remaining.add(n)
  }
  if(warning?.fixed){
   masks.delete(n)
   candidates.delete(n)
   if(!locked.has(n))rejected.add(n)
  }
  if(rejected.has(n)||warning?.fixed||candidates.get(n)?.length||uncoveredDetails(warning,masks.get(n)).length)checked.delete(n)
  if(warning&&(!masks.has(n)||remaining.has(n))){
   if(checked.has(n)&&!warning.requiresMask&&previous.get(n)===warning.code){
    exceptions.set(n,warning.code)
    candidates.set(n,[])
   }else{
    checked.delete(n)
    if(!locked.has(n)&&!privateDetails(warning))rejected.add(n)
   }
  }
  if(masks.has(n)&&!remaining.has(n)&&!candidates.has(n))candidates.set(n,[])
 }
 return {page:data.page,flagged,masks,candidates,remaining,checked,rejected,ignored,exceptions,changed}
}

// Un seul enregistrement à la fois. Si plusieurs gestes se suivent, seule
// la dernière version en attente est envoyée après l'accusé de réception.
export async function reviewJournal({file,hash,source,year,alerts,draft,count,locked,display,signal}){
 const actor=S.data.user.id
 // Une relecture ciblée peut ensuite modifier la carte d'alertes de l'import.
 alerts=new Map(alerts)
 const slot=await reviewSlot(hash,source)
 const context=JSON.stringify(['review-1',actor,year,slot])
 // Une nouvelle alerte impose de relire la page concernée, sans faire
 // perdre les vérifications déjà effectuées sur le reste du document.
 const stamp=Object.fromEntries(await Promise.all([...alerts].map(async([n,w])=>[n,await digest(JSON.stringify(signalData(w)))])))
 const request=payload=>{
  if(S.id!==year||S.data.user.id!==actor||S.locked)throw Error('La session a changé.')
  return api('documentReview',{slot,...payload})
 }
 const [cipher,row]=await Promise.all([codec(file,context),request({op:'load',withSummary:true})])
 const index=await summaryCodec(row.summaryKey,actor,year)
 const profile=index?.(slot)
 signal.throwIfAborted()
 let revision=row.revision,latest,stored,sending,paused=false,closed=false
 let status='ready'
 if(revision){
  try{
   const restored=restoreReview(await cipher.read(row.sealed),count,alerts,locked,stamp)
   signal.throwIfAborted()
   for(const [key,value] of Object.entries(restored)){
    if(value instanceof Map){
     draft[key].clear()
     for(const [n,item] of value)draft[key].set(n,item)
    }else if(value instanceof Set){
     draft[key].clear()
     for(const n of value)draft[key].add(n)
    }
   }
   draft.page=restored.page
   status=restored.changed?'changed':'restored'
  }catch{
   signal.throwIfAborted()
   paused=true
   status='invalid'
  }
 }
 const notify=value=>{status=value;display(value)}
 const capture=()=>snapshot(draft,count,alerts,stamp)
 async function describe(text){
  if(!profile)return null
  const data=JSON.parse(text)
  const name=file.name.replace(/[\u0000-\u001f\u007f\u202a-\u202e\u2066-\u2069]/g,'').slice(0,512)
  return profile.seal(JSON.stringify({name,count,page:data.page,checked:data.checked.length,
   removed:data.removed.length,source:source||null}))
 }
 async function flush(){
  try{
   while(!closed&&stored!==latest){
    const text=latest
    const [sealed,summary]=await Promise.all([cipher.seal(text),describe(text).catch(()=>null)])
    if(closed)return
    const result=await request({op:'save',revision,sealed,summary})
    revision=result.revision
    stored=text
   }
   if(!closed){notify('saved');refreshList()}
  }catch(error){
   paused=true
   notify(error.reviewConflict?'conflict':'error')
  }finally{sending=null}
 }
 function save(retry=false){
  if(closed)return
  if(retry&&status==='error')paused=false
  if(paused)return
  const text=capture()
  if(!retry&&text===latest)return
  latest=text
  notify('saving')
  if(!sending)sending=flush()
 }
 const journal={
  attach(render){display=render;display(status)},
  begin(){
   // Compléter les anciennes fiches seulement une fois le bon PDF rouvert.
   if(latest===undefined&&!(profile&&status==='restored'&&row.hasSummary===false))stored=latest=capture()
   else save()
  },
  save,
  async forget(){
   closed=true
   await sending
   try{
    if(revision){await request({op:'forget',revision});refreshList()}
    return true
   }catch(error){
    closed=false
    paused=true
    notify(error.reviewConflict?'conflict':'error')
    return false
   }
  }
 }
 display(status)
 return journal
}
