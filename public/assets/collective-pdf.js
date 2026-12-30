import {t as l10n, formatText} from './i18n.js'
// Une copie de consultation ne réutilise aucun objet du PDF d’origine. Seuls
// les pixels visibles des pages retenues sont incorporés à un nouveau fichier.
const limit=20*1024*1024
const encoded=new TextEncoder()
export class CopyTooLarge extends Error {}
// Une clé par image effectivement incorporée, valable dans cette relecture
// seulement. Un PDF choisi sur le disque ne possède jamais ces clés.
const copyPages=new WeakMap()
export const copyPageKey=(file,n)=>copyPages.get(file)?.[n-1]
const compactProfiles=[[1400,.73],[1400,.64],[1400,.54],[1250,.52],[1100,.46],[1000,.33]]
const cancelled=()=>new DOMException(l10n('Création de la copie annulée.'),'AbortError')
export const reviewEdge=2400

// Repère de la page telle que le lecteur l'affiche, rotation et recadrage compris.
// Les arrondis vers l'extérieur évitent les bords semi-transparents.
export function maskPixels(canvas,zones){
 const {width:w,height:h}=canvas,ctx=canvas.getContext('2d')
 if(!w||!h||!ctx||ctx.isContextLost?.())throw Error(l10n('Impossible de masquer cette page. Réessayez.'))
 ctx.save()
 try{
  ctx.resetTransform()
  ctx.globalAlpha=1
  ctx.globalCompositeOperation='source-over'
  ctx.fillStyle='#000'
  for(const zone of zones){
   if(!Array.isArray(zone)||zone.length!==4||!zone.every(n=>Number.isFinite(n)&&n>=0&&n<=1)||
      zone[2]<=zone[0]||zone[3]<=zone[1])throw Error(l10n('Zone de masquage invalide. Vérifiez la page.'))
   const x=Math.floor(zone[0]*w)-1,y=Math.floor(zone[1]*h)-1
   ctx.fillRect(x,y,Math.ceil(zone[2]*w)+1-x,Math.ceil(zone[3]*h)+1-y)
  }
 }finally{ctx.restore()}
}

// Les chaînes sont exclusivement des instructions PDF ASCII. Les flux JPEG
// restent binaires et les décalages de la table xref sont comptés en octets.
export function imagePdf(count){
 const chunks=[],offsets=[0]
 let size=0
 function append(chunk){
  if(typeof chunk==='string')chunk=encoded.encode(chunk)
  size+=chunk.size??chunk.byteLength
  if(size>limit)throw new CopyTooLarge(l10n('La copie dépasse 20 Mio. Gardez moins de pages ou préparez plusieurs copies.'))
  chunks.push(chunk)
 }
 function object(body,image){
  const id=offsets.length
  offsets.push(size)
  append(`${id} 0 obj\n${body}\n`)
  if(image){
   append('stream\n')
   append(image)
   append('\nendstream\n')
  }
  append('endobj\n')
 }
 append('%PDF-1.4\n')
 append(Uint8Array.of(37,226,227,207,211,10))
 object('<< /Type /Catalog /Pages 2 0 R >>')
 const kids=Array.from({length:count},(_,i)=>`${3+3*i} 0 R`)
 object(`<< /Type /Pages /Count ${count} /Kids [${kids.join(' ')}] >>`)
 return {
  page(size,canvas,jpeg){
   const w=size.width.toFixed(4),h=size.height.toFixed(4),n=offsets.length
   const draw=`q\n${w} 0 0 ${h} 0 0 cm\n/Im Do\nQ\n`
   object(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${w} ${h}] /Resources << /XObject << /Im ${n+2} 0 R >> >> /Contents ${n+1} 0 R >>`)
   object(`<< /Length ${draw.length} >>\nstream\n${draw}endstream`)
   object(`<< /Type /XObject /Subtype /Image /Width ${canvas.width} /Height ${canvas.height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpeg.size} >>`,jpeg)
  },
  file(){
   const start=size
   append(`xref\n0 ${offsets.length}\n0000000000 65535 f \n`)
   append(offsets.slice(1).map(pos=>String(pos).padStart(10,'0')+' 00000 n \n').join(''))
   append(`trailer\n<< /Size ${offsets.length} /Root 1 0 R >>\nstartxref\n${start}\n%%EOF\n`)
   return new File(chunks,l10n('Copie collective.pdf'),{type:'application/pdf',lastModified:0})
  }
 }
}

export async function openCollectivePdf(file,signal){
 return session(file,signal,true)
}
async function session(file,signal,retry){
 signal?.throwIfAborted()
 if(!file?.size||file.size>limit)throw Error(l10n('Choisissez un PDF de 20 Mio maximum.'))
 const pdfjs=await import('./recognition/pdf.js')
 pdfjs.GlobalWorkerOptions.workerSrc=new URL('./recognition/pdf.worker.js',import.meta.url).href+new URL(import.meta.url).search
 const data=new Uint8Array(await file.arrayBuffer())
 signal?.throwIfAborted()
 // Garder le décodage des images dans PDF.js. En alternant entre les
 // décodeurs du navigateur, les pixels d'un même logo peuvent varier entre
 // l'aperçu, la comparaison et la copie, même lorsque le PDF est identique.
 const job=pdfjs.getDocument({data,stopAtErrors:true,useWasm:false,isEvalSupported:false,useWorkerFetch:false,
  isOffscreenCanvasSupported:false,isImageDecoderSupported:false,
  wasmUrl:new URL('./recognition/',import.meta.url).href,
  disableFontFace:true,enableXfa:false,maxImageSize:24000000,verbosity:0})
 const tasks=new Set()
 let doc,closed=false,lastCopy,previous=new Map()
 function close(){
  if(closed)return
  closed=true
  copyPages.delete(lastCopy)
  lastCopy=null
  previous.clear()
  signal?.removeEventListener('abort',close)
  for(const task of tasks)task.cancel()
  job.destroy().catch(()=>{})
 }
 function check(){
  if(closed)throw cancelled()
 }
 signal?.addEventListener('abort',close,{once:true})
 let signed
 try{
  doc=await job.promise
  const {info}=await doc.getMetadata()
  check()
  if(!doc.numPages||doc.isPureXfa||info.IsXFAPresent)throw Error(l10n('Le rendu de ce PDF ne peut pas être vérifié. Écartez-le et demandez une version collective.'))
  signed=!!info.IsSignaturesPresent
 }catch(error){close();throw signal?.aborted?cancelled():error}
 const count=doc.numPages
 const valid=n=>Number.isInteger(n)&&n>=1&&n<=count
 async function paint(n,edge){
  check()
  if(!valid(n)||!Number.isFinite(edge)||edge<1||edge>3000)throw Error(l10n('Page ou taille de rendu invalide.'))
  const canvas=document.createElement('canvas')
  let page,task,size,rendering=false
  try{
   page=await doc.getPage(n)
   // Un marquage de caviardage ne garantit pas que le texte sous-jacent a
   // réellement disparu. Ne jamais en produire une copie sans ce contrôle.
   const annotations=await page.getAnnotations()
   check()
   if(annotations.some(a=>a.subtype==='Redact'))throw Error()
   // Le viewport intègre la rotation, le cadrage et l’unité de la page.
   size=page.getViewport({scale:1})
   if(![size.width,size.height].every(v=>v>=1&&v<=14400))throw Error()
   const viewport=page.getViewport({scale:edge/Math.max(size.width,size.height)})
   canvas.width=Math.max(1,Math.round(viewport.width))
   canvas.height=Math.max(1,Math.round(viewport.height))
   rendering=true
   const ctx=canvas.getContext('2d',{willReadFrequently:true})
   const transform=[canvas.width/viewport.width,0,0,canvas.height/viewport.height,0,0]
   task=page.render({canvasContext:ctx,viewport,transform,background:'#fff',annotationMode:pdfjs.AnnotationMode.ENABLE})
   tasks.add(task)
   await task.promise
   check()
   if(ctx.isContextLost?.())throw Error()
   // PDF.js peut terminer le rendu malgré l’échec du décodage d’une image.
   // Les objets d’image concernés valent alors null dans le moteur embarqué.
   for(const resources of [page.objs,page.commonObjs]){
    for(const [id,value] of resources)if(value===null&&id.includes('img_'))throw Error()
   }
   return {canvas,size}
  }catch{
   canvas.width=canvas.height=0
   check()
   // PDF.js partage certaines images entre pages. Un échec dans ce cache
   // ne prouve rien sur la page courante. Refaire cette seule page dans un
   // lecteur vierge, avec exactement les mêmes contrôles, y compris à l’export.
   if(rendering&&retry){
    const isolated=await session(file,signal,false)
    try{
     check()
     const fresh=await isolated.render(n,edge)
     if(closed){fresh.width=fresh.height=0;throw cancelled()}
     return {canvas:fresh,size}
    }finally{isolated.close()}
   }
   throw Error(formatText('Impossible de restituer la page {page}. Vérifiez le PDF avant de continuer.',{page:n}))
  }finally{tasks.delete(task);page?.cleanup()}
 }
 const render=async(n,edge=1500)=>{
  const {canvas,size}=await paint(n,edge)
  canvas.dataset.pdfWidth=size.width
  return canvas
 }
 async function build(keptPages,progress=()=>{},redactions=new Map()){
  check()
  if(!Array.isArray(keptPages)||!keptPages.length||keptPages.length>count)throw Error(l10n('Conservez au moins une page du PDF.'))
  const pages=[...keptPages]
  if(pages.some((n,i)=>!valid(n)||i&&n<=pages[i-1]))throw Error(l10n('Sélection de pages invalide.'))
  // Figer la sélection et les masques dans les numéros de l'original.
  const masks=structuredClone(redactions)
  if(!(masks instanceof Map)||[...masks].some(([n,zones])=>!valid(n)||!Array.isArray(zones)||!zones.length))
   throw Error(l10n('Vérifiez les zones à masquer.'))
  const keys=pages.map(n=>JSON.stringify(masks.get(n)||[]))
  // Seule la dernière copie réussie détermine le réglage de départ.
  // Une sélection trop lourde ne doit pas dégrader la tentative suivante.
  let compact=previous.values().next().value?.compact??false
  const unchanged=i=>previous.get(pages[i])?.mask===keys[i]
  if(lastCopy&&previous.size===pages.length&&pages.every((_,i)=>unchanged(i))){
   progress(pages.length,pages.length,compact,{reused:pages.length})
   check()
   return lastCopy
  }
  // Ne pas remonter en qualité après une correction. Cela changerait les
  // pixels et les résultats de lecture des autres pages sans raison.
  const trim=(images,bytes)=>{
   if(bytes<=limit)return bytes
   if(!compact)throw new CopyTooLarge()
   // Limiter la mémoire même pour 200 scans très denses. La mesure suffit
   // tant que l'image devra être réencodée au palier suivant.
   const largest=images.reduce((a,b)=>b.jpeg&&(!a||b.bytes>a.bytes)?b:a,null)
   images[images.indexOf(largest)]={...largest,jpeg:null}
   return bytes-largest.bytes
  }
  const prepare=async()=>{
   const images=[]
   let bytes=0,reused=0
   for(const [i,n] of pages.entries()){
    check()
    const old=previous.get(n)
    const reuse=unchanged(i)&&old.compact===compact
    const level=compact&&old?.compact?old.level:0
    const image=reuse?old:await encodePage(n,masks.get(n),keys[i],pages.length,compact,level)
    if(reuse)reused++
    images.push(image)
    bytes=trim(images,bytes+image.bytes)
    progress(i+1,pages.length,compact,{reused})
    check()
   }
   return images
  }
  function assemble(images){
   const pdf=imagePdf(images.length)
   for(const image of images){
    if(!image.jpeg)throw new CopyTooLarge()
    pdf.page(image.size,image,image.jpeg)
   }
   // Le générateur contrôle aussi les octets du catalogue et de la table xref.
   const result=pdf.file()
   result.maskedPages=pages.flatMap((n,i)=>masks.has(n)?[i+1]:[])
   copyPages.delete(lastCopy)
   copyPages.set(result,images.map(image=>image.key))
   previous=new Map(images.map((image,i)=>[pages[i],image]))
   lastCopy=result
   return result
  }
  if(!compact)try{return assemble(await prepare())}
  catch(error){
   if(!(error instanceof CopyTooLarge))throw error
   check()
   compact=true
  }
  progress(0,pages.length,true)
  const images=await prepare()
  try{return assemble(images)}
  catch(error){if(!(error instanceof CopyTooLarge))throw error}

  // Seules les images les plus lourdes changent. Réserver la place des
  // objets PDF, puis vérifier le poids exact, y compris au dernier palier.
  const budget=limit-640*images.length-512
  let total=images.reduce((s,image)=>s+image.bytes,0)
  let retained=images.reduce((s,image)=>s+(image.jpeg?image.bytes:0),0)
  // Sauter les petits ajustements si les mesures montrent qu'il faudrait
  // diviser la taille par deux ou davantage.
  const ratio=total/budget
  const first=ratio>2.5?5:ratio>2?4:ratio>1.5?3:ratio>1.22?2:1
  for(let level=first;level<compactProfiles.length;level++){
   const order=images.map((_,i)=>i).filter(i=>!images[i].jpeg||images[i].level<level)
   order.sort((a,b)=>Number(!!images[a].jpeg)-Number(!!images[b].jpeg)||images[b].bytes-images[a].bytes)
   for(const [j,i] of order.entries()){
    check()
    const old=images[i],n=pages[i]
    const next=await encodePage(n,masks.get(n),keys[i],pages.length,true,Math.max(old.level,level))
    if(next.bytes<old.bytes||!old.jpeg){
     total+=next.bytes-old.bytes
     images[i]=next
     retained=trim(images,retained-(old.jpeg?old.bytes:0)+next.bytes)
    }
    progress(j+1,order.length,true,{level:level-first+1,levels:compactProfiles.length-first,bytes:total,page:n})
    check()
    if(total<=budget&&retained===total)return assemble(images)
   }
   if(total<=limit){
    // Récupérer une image libérée pour tenir le budget mémoire, au même
    // réglage et depuis l'original, avant de calculer la taille PDF exacte.
    for(const [i,image] of images.entries())if(!image.jpeg){
     const n=pages[i]
     images[i]=await encodePage(n,masks.get(n),keys[i],pages.length,true,image.level)
     total+=images[i].bytes-image.bytes
     retained+=images[i].bytes
    }
    try{return assemble(images)}
    catch(error){if(!(error instanceof CopyTooLarge))throw error}
   }
  }
  throw new CopyTooLarge(l10n('La copie dépasse encore 20 Mio au seuil de lisibilité. Réduisez la sélection pour préparer plusieurs copies. Les pages vérifiées et les masques sont conservés.'))
 }
 // Toujours repartir de la source, jamais d'un JPEG déjà compressé.
 async function encodePage(n,zones,mask,count,compact,level){
  const [edge,quality]=compact?compactProfiles[level]:[count>80?1600:count>40?1900:2200,count>40 ? .80 : .89]
  const {canvas:source,size}=await paint(n,zones?reviewEdge:edge)
  let canvas=source
  try{
   if(zones){
    // Même grille de pixels que l'aperçu. Effacer AVANT toute réduction ou
    // compression pour ne jamais échantillonner le texte sous le rectangle.
    maskPixels(source,zones)
    canvas=document.createElement('canvas')
    canvas.width=Math.max(1,Math.round(source.width*edge/reviewEdge))
    canvas.height=Math.max(1,Math.round(source.height*edge/reviewEdge))
    canvas.getContext('2d').drawImage(source,0,0,canvas.width,canvas.height)
    if(source.getContext('2d').isContextLost?.())throw Error(l10n('La page masquée doit être relue.'))
    maskPixels(canvas,zones)
   }
   const jpeg=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',quality))
   check()
   if(!jpeg?.size||jpeg.type!=='image/jpeg'||canvas.getContext('2d').isContextLost?.())throw Error(formatText('Encodage impossible pour la page {page}.',{page:n}))
   return {size,width:canvas.width,height:canvas.height,jpeg,bytes:jpeg.size,key:{},mask,compact,level}
  }finally{source.width=source.height=0;if(canvas!==source)canvas.width=canvas.height=0}
 }
 return {count,render,build,close,signed}
}
