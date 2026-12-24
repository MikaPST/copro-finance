import {openCollectivePdf,reviewEdge} from './collective-pdf.js'

// Une correction concerne une page et un signal précis. Changer la version si
// la détection ou les conditions de réutilisation changent. Les deux empreintes
// intermédiaires ne quittent jamais le navigateur.
const version='copro-masquage-1'
const rendered=new WeakMap()
const hex=bytes=>Array.from(new Uint8Array(bytes),b=>b.toString(16).padStart(2,'0')).join('')
const digest=async data=>hex(await crypto.subtle.digest('SHA-256',data))
const signature=parts=>digest(new TextEncoder().encode(JSON.stringify(parts)))

function personalMarker(text){
 const body=text.normalize('NFD').replace(/\p{M}/gu,'').replace(/\s+/g,' ').toLowerCase()
 return /\b(?:iban|je soussignee?|numero de lot|mandataire)\b/.test(body)||
  /\b(?:e-?mail|courriel|adresse|telephone|contact|mobile|coordonnees?) (?:privee?|personnel(?:le)?)s?\b/.test(body)||
  /\b(?:portable|coproprietaires?|destinataire|membres du (?:cs|conseil syndical)|nom du coproprietaire)\s*[:\-]/.test(body)||
  /(?:^|\s)(?:0|\+33\s?)[67](?:[ .-]?\d{2}){4}(?!\d)/.test(body)
}

export async function prepareRedactions(pdf,alerts){
 if(!globalThis.crypto?.subtle)return alerts
 for(const [n,warning] of alerts){
  if(warning.fixed||warning.requiresMask||!['representative','identity'].includes(warning.code)||pdf.incomplete?.includes(n))continue
  const text=pdf.pages[n-1]?.trim()
  if(!text||personalMarker(text))continue
  try{
   const signal=await signature([version,warning.code,text,warning.zones||[]])
   alerts.set(n,{...warning,signal})
  }catch{ /* Sans empreinte fiable, conserver la vérification habituelle. */ }
 }
 return alerts
}

// Une deuxième lecture sur l'image de la copie peut découvrir un autre nom
// avec le même motif. Tolérer les petites variations de cadrage de l'OCR,
// jamais une zone supplémentaire ou un indice devenu non mémorisable.
export function coversRedaction(before,after){
 if(!before?.signal||!after?.signal||before.code!==after.code||after.fixed)return false
 return coversZones(before,after)
}

// Une validation ponctuelle ne couvre pas non plus une nouvelle zone.
export function coversZones(before,after){
 const initial=before?.zones||[],zones=after.zones||[]
 return zones.length<=initial.length&&zones.every(([x,y,u,v])=>
  initial.some(([a,b,c,d])=>x>=a-.015&&y>=b-.015&&u<=c+.015&&v<=d+.015))
}

// La couche texte seule ne voit pas un nom ajouté en image ou une signature.
// Toujours utiliser le rendu de vérification AVANT l'application des masques.
export async function redactionKey(warning,canvas){
 if(!warning?.signal||warning.fixed||!canvas?.width||!canvas.height)return
 try{
  const {width,height}=canvas,ctx=canvas.getContext('2d')
  const pixels=ctx.getImageData(0,0,width,height).data
  if(ctx.isContextLost?.()||pixels.length!==width*height*4)return
  const image=await digest(pixels)
  return await signature([version,warning.code,warning.signal,width,height,image])
 }catch{ /* Une erreur de lecture ne vaut jamais correspondance. */ }
}

// Une seule image à la fois, uniquement pour une famille déjà connue. Garder
// la clé en mémoire le temps de l'import, jamais le canevas ni le texte.
export function redactionModels(rules=[]){
 return new Map(rules.filter(r=>r.scope==='redaction').map(r=>[r.key,r]))
}
export function recognized(warning,models){
 const model=models.get(rendered.get(warning))
 return !warning?.fixed&&model?.enabled&&model.type===warning?.code?model:null
}
export async function compareRedactions({alerts,models,file,signal,progress,pdf}){
 const codes=new Set([...models.values()].filter(r=>r.enabled).map(r=>r.type))
 if(!codes.size)return
 const pending=[...alerts].filter(([,w])=>w.signal&&!w.fixed&&codes.has(w.code)&&!rendered.has(w))
 if(!pending.length)return
 let reader=pdf
 try{
  reader??=await openCollectivePdf(file,signal)
  for(const [index,[n,warning]] of pending.entries()){
   signal.throwIfAborted()
   progress(n,index/pending.length)
   let canvas
   try{
    canvas=await reader.render(n,reviewEdge)
    const key=await redactionKey(warning,canvas)
    if(key)rendered.set(warning,key)
   }catch{ /* Une page non reconnue reste à traiter normalement. */ }
   finally{if(canvas)canvas.width=canvas.height=0}
  }
 }catch{ /* Un échec de comparaison ne bloque pas la relecture. */ }
 finally{if(!pdf)reader?.close()}
 signal.throwIfAborted()
}

// Les pages sont celles de la copie effectivement produite. Le brouillon de
// relecture peut encore être modifié après le retour au résumé.
export function copyRules(pages,decisions,exceptions,masks){
 const rules=[]
 for(const [index,n] of pages.entries()){
  const rule=decisions.get(n)
  if(rule&&!masks.has(n)&&exceptions.get(n)===rule.code)rules.push({...rule,page:index+1})
 }
 return rules
}

export function redactionSummary(rules=[]){
 const learned=rules.filter(r=>!r.rev).map(r=>r.page)
 const used=rules.filter(r=>r.rev).map(r=>r.page)
 return (learned.length?'<p>Faux positifs à retenir après enregistrement · copie p. '+learned.join(', ')+'</p>':'')+
  (used.length?'<p>Pages reconnues et revérifiées · copie p. '+used.join(', ')+'</p>':'')
}
