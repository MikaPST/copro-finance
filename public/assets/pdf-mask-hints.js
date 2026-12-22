// Coordonnées normalisées dans la page affichée (rotation et cadre de lecture
// compris). Ne garder ni les noms ni le texte de travail dans les propositions.
const clamp=n=>Math.min(1,Math.max(0,n))
const valid=b=>b.every(Number.isFinite)&&b[0]<b[2]&&b[1]<b[3]
const union=(a,b)=>[Math.min(a[0],b[0]),Math.min(a[1],b[1]),Math.max(a[2],b[2]),Math.max(a[3],b[3])]

export function textMaskHints(page,content,targets){
 const viewport=page.getViewport({scale:1}),lines=[]
 let row
 for(const item of content.items){
  if(!item.str?.trim()||!item.transform)continue
  const [a,b,c,d,x,y]=item.transform,length=Math.hypot(a,b)
  if(!length||!item.width||!Math.hypot(c,d)||content.styles?.[item.fontName]?.vertical)continue
  const vx=a/length,vy=b/length
  const baseline=-x*vy+y*vx
  const style=content.styles?.[item.fontName]
  const top=Math.max(.88,Math.min(1.15,style?.ascent||.9))
  const bottom=Math.min(-.24,Math.max(-.45,style?.descent||-.25))
  const corners=[]
  for(const u of [0,item.width])for(const v of [top,bottom]){
   const [px,py]=viewport.convertToViewportPoint(x+u*vx+c*v,y+u*vy+d*v)
   corners.push([px/viewport.width,py/viewport.height])
  }
  const xs=corners.map(v=>v[0]),ys=corners.map(v=>v[1])
  const box=[Math.min(...xs),Math.min(...ys),Math.max(...xs),Math.max(...ys)].map(clamp)
  if(!valid(box))continue
  if(!row||Math.abs(row.baseline-baseline)>Math.min(2,length*.25)||Math.abs(vx-row.vx)+Math.abs(vy-row.vy)>.02){
   row={baseline,vx,vy,parts:[]}
   lines.push(row)
  }
  row.parts.push({text:item.str.trim(),box})
  if(item.hasEOL)row=null
 }
 return locate(lines,false,targets)
}

// Tesseract renvoie les mots dans le repère du canevas effectivement lu.
// Une ligne sans coordonnées fiables reste à examiner manuellement.
export function scanMaskHints(tsv,width,height,targets){
 if(!tsv||!width||!height)return []
 const rows=new Map()
 for(const line of tsv.split('\n')){
  const cols=line.split('\t')
  if(cols[0]!=='5'||!cols[11]?.trim())continue
  const key=cols.slice(1,5).join('-'),[x,y,w,h]=cols.slice(6,10).map(Number)
  const box=[x/width,y/height,(x+w)/width,(y+h)/height].map(clamp)
  if(!valid(box))continue
  if(!rows.has(key))rows.set(key,{parts:[]})
  const confidence=cols[10]?.trim()?Number(cols[10]):NaN
  rows.get(key).parts.push({text:cols[11].trim(),box,confidence})
 }
 return locate([...rows.values()],true,targets)
}

const plain=text=>text.normalize('NFD').replace(/\p{M}/gu,'').replace(/\s+/g,' ').trim()

// Le contrôle de page et les cadres utilisent les mêmes indices, y compris
// après la seconde lecture OCR. Deux durées ne constituent pas une liste.
export function voterLines(lines){
 const context=/\b(?:ont vote|a vote|ont pris part au vote|abstenus?|abstentions?|opposants?|voix (?:pour|contre)|presents et representes)\b/i
 const number=/(?:^|[-'’ ])(?:zero|un|une|deux|trois|quatre|cinq|six|sept|huit|neuf|dix|onze|douze|treize|quatorze|quinze|seize|vingts?|trente|quarante|cinquante|soixante|cents?|mille|millions?)$/i
 const units=/^\s*(?:(?:ans?|annees?|mois|semaines?|jours?|heures?|minutes?|exemplaires?|euros?|pages?|copies?|pour cent)\b|%|€)/i
 const candidate=/([\p{L}’'-]{2,80})\s+([\p{L}’'-]{2,80})\s*\(\s*(\d{1,5})\s*\)/gu
 const hits=[],result=new Set(),rows=lines.map(plain)
 let voting=false
 for(const [i,line] of rows.entries()){
  const previous=rows[i-1]||''
  // La reconnaissance peut renvoyer le prénom ou les tantièmes en début
  // de ligne suivante. Ne pas rattacher le titre de la liste à un nom.
  const split=/^(?:[\p{L}’'-]{2,80} *)?\( *\d{1,5} *\)/u.test(line)&&
   /(?:^| )\p{Lu}[\p{L}’'-]+$/u.test(previous)&&!context.test(previous)
  const body=split?previous+' '+line:line
  const explicit=context.test(line)
  voting ||= explicit||/\btantiemes?\b/i.test(line)
  for(const match of body.matchAll(candidate)){
   const [full,first,last,n]=match
   const end=match.index+full.length
   if(split&&end<=previous.length)continue
   const after=body.slice(end,end+40).trimStart()||rows[i+1]||''
   if(number.test(last)||units.test(after)||/^(?:articles?|annexes?|paragraphes?|clauses?|numero|resolutions?)$/i.test(last))continue
   const capitals=/^\p{Lu}/u.test(first)&&/^\p{Lu}/u.test(last)
   if(/^(?:19|20)\d{2}$/.test(n)&&!(capitals&&(explicit||context.test(previous))))continue
   hits.push({i,capitals,wrap:split&&match.index<previous.length})
  }
 }
 const list=hits.length>=2&&(hits.some(h=>h.capitals)||hits.length>=3)
 if(voting||list)for(const {i,wrap} of hits){
  if(wrap)result.add(i-1)
  result.add(i)
 }
 return result
}

const civil=/(?:^|[\s,;:])(?:m\.|mr\.?|mme\.?|monsieur|madame|mlle\.?)\s+[\p{L}’'-]{2,}/iu

// Une référence de teinte « 12-34567 pour … », un total ou un nombre de
// tantièmes ne désignent pas une commune. Une adresse peut comporter un CEDEX.
export const postalCode=/(?:^|[\s,;:])(?:f-)?\d{5}[ \t]+(?!(?:tantiemes?|voix|euros?|eur|pour|sur|parts?|actions?|mr|mme)\b)\p{L}{2,}/iu
const street=/(?:^|[\s,;:])\d{1,4}[ ,]*(?:(?:bis|ter) )?(?:rue|quai|bd|boulevard|impasse|avenue|allee|chemin|place|route|cours|voie|av|rte)\b/i
const contactLabel=/\b(?:destinataire|a l.attention de|facture a|adresse (?:de (?:correspondance|facturation|livraison)|personnelle|privee|du coproprietaire))\b/i
const lotNumber=/\blot\s*(?:n[°ºo.]|numero)?\s*\d{1,5}\b/i
const financial=/^(?:facture|fournisseur|date|total|montant|tva|net a payer|echeance|prix|solde|budget|charges|resolution|question)\b|€|\bEUR\b/i

// Repérer les lignes du bloc du destinataire, dans le texte et dans les
// positions PDF/OCR. Ne pas étendre le cadre jusqu'au reste de la facture.
export function recipientLines(lines){
 const result=new Set()
 for(const [i,row] of lines.entries()){
  if(!civil.test(row)&&!contactLabel.test(row))continue
  const personal=/\badresse (?:personnelle|privee|du coproprietaire)\b/i.test(row)
  const after=row.slice(row.search(civil.test(row)?civil:contactLabel))
  let end=personal||street.test(after)||postalCode.test(after)?i:-1
  for(let j=i+1;j<lines.length&&j<=i+4;j++){
   const next=lines[j]
   if(financial.test(next)&&!street.test(next)&&!postalCode.test(next))break
   if(street.test(next)||postalCode.test(next)){
    end=j
    if(postalCode.test(next))break
   }else if(next&&(!/^(?:bat(?:iment)?\.?|appt|appartement|residence|etage|chez|bp|escalier|lot|lieu.dit)\b/i.test(next)&&
      !(j===i+1&&contactLabel.test(row)&&next.length<65)))break
  }
  if(end>=i)for(let k=i;k<=end;k++)result.add(k)
 }
 return result
}

export const namedLot=line=>civil.test(line)&&lotNumber.test(line)
export const privateDetails=warning=>!!warning?.requiresMask&&
 ['recipient','identity'].includes(warning.other||warning.code)

// Une simple marque ailleurs sur la facture ne couvre pas son destinataire.
// Accepter plusieurs tracés et une marge d'ajustement autour de chaque ligne.
// La relecture visuelle et le nouveau contrôle OCR restent indispensables.
export function uncoveredDetails(warning,masks=[]){
 if(!privateDetails(warning)||!warning.targets?.length)return []
 return warning.targets.filter(([x,y,u,v])=>{
  const mid=(y+v)/2
  return [.2,.5,.8].some(f=>{
   const at=x+(u-x)*f
   return !masks.some(([l,t,r,b])=>l<=at&&at<=r&&t<=mid&&mid<=b)
  })
 })
}

// Un scan dégradé peut fabriquer une civilité dans une grille ou un cachet.
// La seule présence d'un tableau ou d'une entreprise ne suffit jamais.
function scanArtifact(rows,i){
 const {parts}=rows[i]
 const j=parts.findIndex(p=>/^(?:mr|mme)$/.test(p.text))
 const title=parts[j],word=parts[j+1]
 if(!title||!word||!/^[a-z]{2,3}$/.test(word.text))return false
 if(![title,word].every(p=>p.confidence>=0&&p.confidence<45))return false
 if(civil.test(plain(parts.map((p,k)=>k===j?'·':p.text).join(' '))))return false
 const [x,y,right,bottom]=title.box,h=bottom-y
 if(word.box[1]>=bottom||word.box[3]<=y||word.box[0]-right>.035)return false

 // En-tête sur plusieurs colonnes. La grille a grossi le premier fragment
 // et les deux mots sont isolés entre deux larges espaces horizontaux.
 const before=parts[j-1],after=parts[j+2]
 if(before&&after&&title.confidence<15&&word.box[3]-word.box[1]<h/3&&
    x-before.box[2]>.07&&after.box[0]-word.box[2]>.07)return true

 // Dans le cachet, le routage postal est suivi de deux lignes de coordonnées
 // d'entreprise. Exiger les deux mentions à proximité dans la même colonne.
 if(j!==2||parts.length!==4||!/^(?:CS|BP|TSA)$/.test(parts[0].text)||!/^\d{5}$/.test(parts[1].text))return false
 if(x-before.box[2]>.035||word.box[2]-parts[0].box[0]>.25)return false
 const below=rows.slice(i+1,i+5).flatMap(r=>r.parts)
  .filter(({box})=>box[1]>y&&box[1]-y<4*h&&box[0]>=parts[0].box[0]&&box[0]<=word.box[2])
 return below.some(p=>/^tel[.:]?$/i.test(plain(p.text)))&&below.some(p=>/^(?:RCS|SIRET|SIREN)$/i.test(p.text))
}

function locate(lines,scan=false,targets){
 const rows=lines.map(({parts})=>({parts,body:plain(parts.map(p=>p.text).join(' '))}))
 const label=/(?:^|\s)(?:membres du (?:cs|conseil syndical)|nom (?:et prenom|du coproprietaire)|coproprietaire|destinataire|nom de famille|prenom)\s*[:\-]\s*\p{L}{2,}/iu
 const contact=/[\w.+-]{1,64}@[\w-]+(?:\.[\w-]+)+|(?:^|\s)(?:0|\+33\s?)[67](?:[ .-]?\d{2}){4}(?!\d)/
 const votes=voterLines(rows.map(r=>r.body))
 const recipients=recipientLines(rows.map(r=>r.body))
 const output=[]
 let lastKind=''
 for(const [i,{parts,body}] of rows.entries()){
  const names=votes.has(i)
  const address=recipients.has(i)
  const identity=address||label.test(body)||(civil.test(body)&&(!scan||!scanArtifact(rows,i)))
  // Dans les conditions générales, « données à caractère personnel » décrit
  // souvent les droits du client et le courriel du service qui les traite.
  const nearby=(rows[i-1]?.body||'')+' '+body
  const personalContact=contact.test(body)&&(
   /\b(?:coproprietaires?|portable|residents?|membres? du (?:cs|conseil syndical))\b/i.test(nearby)||
   /\b(?:e-?mail|courriel|adresse|telephone|contact|mobile|coordonnees?)\s+(?:privee?|personnel(?:le)?)s?\b/i.test(nearby))
  if(!names&&!identity&&!personalContact){lastKind='';continue}
  // Conserver les montants en colonnes distinctes des données individuelles.
  // Une chaîne PDF indivisible sera présentée en entier pour ajustement visuel.
  const currency=/(?:€|\bEUR\b)/i
  let relevant=parts.filter((p,j)=>{
   if(currency.test(p.text))return civil.test(p.text)||label.test(p.text)||contact.test(p.text)||/\(\s*\d+\s*\)/.test(p.text)
   // Sur un scan, le montant et la devise occupent souvent plusieurs mots.
   if(/^[+\-−\d,. ]+$/.test(p.text)&&currency.test(parts.slice(j+1,j+4).map(next=>next.text).join(' ')))return false
   return true
  })
  if(!relevant.length)continue
  // Isoler la colonne du destinataire lorsque le total ou les références
  // de la facture figurent à la même hauteur mais dans une autre colonne.
  if(address&&!names){
   const columns=[]
   for(const p of relevant){
    if(!columns.length||p.box[0]-columns.at(-1).at(-1).box[2]>.065)columns.push([])
    columns.at(-1).push(p)
   }
   const identified=columns.filter(column=>{
    const text=plain(column.map(p=>p.text).join(' '))
    return civil.test(text)||contactLabel.test(text)||street.test(text)||postalCode.test(text)||lotNumber.test(text)
   })
   if(identified.length)relevant=identified.flat()
  }
  // Sur un scan, deux colonnes peuvent partager une ligne OCR. Détacher
  // uniquement un routage CEDEX isolé, sans toucher au texte de l'alerte.
  if(scan&&identity&&!names&&!personalContact&&relevant.length===parts.length){
   const split=parts.findIndex((p,j)=>j>0&&p.box[0]-parts[j-1].box[2]>.20)
   if(split>0){
    const left=plain(parts.slice(0,split).map(p=>p.text).join(' '))
    const right=plain(parts.slice(split).map(p=>p.text).join(' '))
    if(/^\d{5} [A-Z'’-]+(?: [A-Z'’-]+){0,4} CEDEX(?: \d{1,2})?$/.test(left)&&
       !civil.test(left)&&!label.test(left)&&civil.test(right))relevant=parts.slice(split)
   }
  }
  const [x,y,u,v]=relevant.map(p=>p.box).reduce(union)
  const zone=[x-.004,y-.002,u+.004,v+.002].map(clamp)
  if(!valid(zone))continue
  // Ne pas imposer le cadre de toute une ligne mixte (montant, résolution
  // ou texte courant). Les repères ne contiennent ni texte ni identité.
  if(address&&targets&&!names){
   const text=plain(relevant.map(p=>p.text).join(' '))
   if(text.length<80&&!financial.test(text)&&
      (street.test(text)||postalCode.test(text)||civil.test(text)&&!contactLabel.test(text)))targets.push([x,y,u,v])
  }
  const kind=names?'votes':address?'recipient':'contact'
  const previous=output.at(-1)
  if(previous&&kind===lastKind&&zone[1]>=previous[1]&&zone[1]-previous[3]<.006&&
     Math.min(previous[2],zone[2])>Math.max(previous[0],zone[0])&&zone[3]-previous[1]<.28){
   output[output.length-1]=union(previous,zone)
  }else output.push(zone)
  lastKind=kind
 }
 return output
}
