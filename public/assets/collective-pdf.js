// Une copie de consultation ne réutilise aucun objet du PDF d’origine. Seuls
// les pixels visibles des pages retenues sont incorporés à un nouveau fichier.
const limit=20*1024*1024
const encoded=new TextEncoder()
class CopyTooLarge extends Error {}
const cancelled=()=>new DOMException('Création de la copie annulée.','AbortError')
export const reviewEdge=2400

// Repère de la page telle que le lecteur l'affiche, rotation et recadrage compris.
// Les arrondis vers l'extérieur évitent les bords semi-transparents.
export function maskPixels(canvas,zones){
 const {width:w,height:h}=canvas,ctx=canvas.getContext('2d')
 if(!w||!h||!ctx||ctx.isContextLost?.())throw Error('Impossible de masquer cette page. Réessayez.')
 ctx.save()
 try{
  ctx.resetTransform()
  ctx.globalAlpha=1
  ctx.globalCompositeOperation='source-over'
  ctx.fillStyle='#000'
  for(const zone of zones){
   if(!Array.isArray(zone)||zone.length!==4||!zone.every(n=>Number.isFinite(n)&&n>=0&&n<=1)||
      zone[2]<=zone[0]||zone[3]<=zone[1])throw Error('Zone de masquage invalide. Vérifiez la page.')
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
  if(size>limit)throw new CopyTooLarge('La copie dépasse 20 Mio. Gardez moins de pages ou préparez plusieurs copies.')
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
   return new File(chunks,'Copie collective.pdf',{type:'application/pdf',lastModified:0})
  }
 }
}

export async function openCollectivePdf(file,signal){
 return session(file,signal,true)
}
async function session(file,signal,retry){
 signal?.throwIfAborted()
 if(!file?.size||file.size>limit)throw Error('Choisissez un PDF de 20 Mio maximum.')
 const pdfjs=await import('./recognition/pdf.js')
 pdfjs.GlobalWorkerOptions.workerSrc=new URL('./recognition/pdf.worker.js',import.meta.url).href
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
 let doc,closed=false
 function close(){
  if(closed)return
  closed=true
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
  if(!doc.numPages||doc.isPureXfa||info.IsXFAPresent)throw Error('Le rendu de ce PDF ne peut pas être vérifié. Écartez-le et demandez une version collective.')
  signed=!!info.IsSignaturesPresent
 }catch(error){close();throw signal?.aborted?cancelled():error}
 const count=doc.numPages
 const valid=n=>Number.isInteger(n)&&n>=1&&n<=count
 async function paint(n,edge){
  check()
  if(!valid(n)||!Number.isFinite(edge)||edge<1||edge>3000)throw Error('Page ou taille de rendu invalide.')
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
   throw Error(`Impossible de restituer la page ${n}. Vérifiez le PDF avant de continuer.`)
  }finally{tasks.delete(task);page?.cleanup()}
 }
 const render=async(n,edge=1500)=>{
  const {canvas,size}=await paint(n,edge)
  canvas.dataset.pdfWidth=size.width
  return canvas
 }
 async function build(keptPages,progress=()=>{},redactions=new Map()){
  check()
  if(!Array.isArray(keptPages)||!keptPages.length||keptPages.length>count)throw Error('Conservez au moins une page du PDF.')
  const pages=[...keptPages]
  if(pages.some((n,i)=>!valid(n)||i&&n<=pages[i-1]))throw Error('Sélection de pages invalide.')
  // Figer la sélection pendant les deux essais, dans les numéros de l'original.
  const masks=structuredClone(redactions)
  if(!(masks instanceof Map)||[...masks].some(([n,zones])=>!valid(n)||!Array.isArray(zones)||!zones.length))
   throw Error('Vérifiez les zones à masquer.')
  try{return await encode(pages,progress,false,masks)}
  catch(error){
   if(!(error instanceof CopyTooLarge))throw error
   // Repartir des pages de l’original, jamais d’un JPEG déjà recompressé.
   check()
   progress(0,pages.length,true)
   return encode(pages,progress,true,masks)
  }
 }
 async function encode(pages,progress,compact,masks){
  const pdf=imagePdf(pages.length)
  // Une page haute résolution à la fois. Ne jamais ignorer une page pour gagner de la place.
  const edge=compact?1400:pages.length>80?1600:pages.length>40?1900:2200
  const quality=compact ? .73 : pages.length>40 ? .80 : .89
  for(const [i,n] of pages.entries()){
   const zones=masks.get(n)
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
     if(source.getContext('2d').isContextLost?.())throw Error('La page masquée doit être relue.')
     maskPixels(canvas,zones)
    }
    const jpeg=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',quality))
    check()
    if(!jpeg?.size||jpeg.type!=='image/jpeg'||canvas.getContext('2d').isContextLost?.())throw Error(`Encodage impossible pour la page ${n}.`)
    pdf.page(size,canvas,jpeg)
   }finally{source.width=source.height=0;if(canvas!==source)canvas.width=canvas.height=0}
   progress(i+1,pages.length,compact)
   check()
  }
  const result=pdf.file()
  // Seulement en mémoire, pour la relecture OCR de la nouvelle pagination.
  result.maskedPages=pages.flatMap((n,i)=>masks.has(n)?[i+1]:[])
  return result
 }
 return {count,render,build,close,signed}
}
