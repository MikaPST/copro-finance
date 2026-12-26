import {layout} from './syndic-tables.js'
import {hasGrid,landscape,readAnnex,sheetFrame} from './syndic-annex.js'
import {collectionKind} from './syndic-review.js'
import {textMaskHints,scanMaskHints} from './pdf-mask-hints.js'
import {signatureHints} from './pdf-signature.js'
import {copyPageKey} from './collective-pdf.js'
// Uniquement pour les images produites dans la fenêtre de relecture en cours.
// Ni l'original, ni une autre copie du disque, ni les décisions de l'utilisateur
// ne peuvent alimenter ce cache. Les contrôles du document sont toujours rejoués.
const scanResults=new WeakMap()
// PDF.js et le modèle français sont fournis avec le portail. Aucune URL de service externe.
const local=name=>new URL('./recognition/'+name,import.meta.url).href
// Les scripts lancés dans un Worker ne passent pas par la table des imports de la page.
const workerUrl=name=>local(name)+new URL(import.meta.url).search
export async function fingerprint(file){
 if(!crypto.subtle)throw Error('La vérification des doublons nécessite une connexion HTTPS ou une démo locale.')
 const bytes=await crypto.subtle.digest('SHA-256',await file.arrayBuffer())
 return Array.from(new Uint8Array(bytes),b=>b.toString(16).padStart(2,'0')).join('')
}
function lines(items){
 const texts=[]
 for(const item of items){
  if(!item.str?.trim())continue
  const x=item.transform[4],y=item.transform[5]
  const last=texts.at(-1)
  if(!last||Math.abs(last.y-y)>2||last.end)texts.push({y,parts:[],end:false})
  const row=texts.at(-1)
  row.parts.push({x,value:item.str.trim()})
  row.end=item.hasEOL
 }
 return texts.map(row=>row.parts.sort((a,b)=>a.x-b.x).map(i=>i.value).join(' ')).join('\n')
}
async function render(doc,n,canvas,edge){
 const page=await doc.getPage(n)
 const size=page.getViewport({scale:1})
 const scale=Math.min(3,edge/Math.max(size.width,size.height))
 const viewport=page.getViewport({scale})
 canvas.width=Math.ceil(viewport.width)
 canvas.height=Math.ceil(viewport.height)
 await page.render({canvasContext:canvas.getContext('2d'),viewport,isEvalSupported:false}).promise
 page.cleanup()
 return size
}
async function ocr(progress){
 const {default:Tesseract}=await import('./recognition/tesseract.esm.min.js')
 return Tesseract.createWorker('fra',1,{
  workerPath:workerUrl('worker.min.js'),workerBlobURL:false,
  corePath:local('tesseract-core-lstm.wasm.js'),langPath:local('').replace(/\/$/,''),
  gzip:false,cacheMethod:'none',errorHandler:()=>{},logger:m=>{if(m.status==='recognizing text')progress(m.progress)}
 })
}
const batchSize=25

// Arrêter Tesseract ne rejette pas toujours la promesse de reconnaissance.
// Libérer aussi le lecteur si l'utilisateur ferme la fenêtre en cours de scan.
async function interruptible(task,signal){
 let stop
 const cancelled=new Promise((_,reject)=>{
  stop=()=>reject(signal.reason)
  signal.addEventListener('abort',stop,{once:true})
  if(signal.aborted)stop()
 })
 try{return await Promise.race([task,cancelled])}
 finally{signal.removeEventListener('abort',stop)}
}

export async function readPdf(file,progress,signal,selection=null){
 signal.throwIfAborted()
 const imageCopy=(await file.slice(15,120).text()).startsWith('1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count ')
 const pdfjs=await import('./recognition/pdf.js')
 pdfjs.GlobalWorkerOptions.workerSrc=workerUrl('pdf.worker.js')
 const data=new Uint8Array(await file.arrayBuffer())
 signal.throwIfAborted()
 const job=pdfjs.getDocument({data,useWasm:false,wasmUrl:local(''),isEvalSupported:false,
  useWorkerFetch:false,disableFontFace:true,enableXfa:false,maxImageSize:24000000,verbosity:0})
 let worker,closed=false,scans=0,reportScan=()=>{}
 const pages=[],incomplete=new Set(),positions=[],maskHints=new Map(),signatures=new Map(),privateTargets=new Map()
 function inspectInk(canvas,n){
  try{
   const zones=signatureHints(canvas)
   if(zones.length)signatures.set(n,zones)
  }catch{signal.throwIfAborted();incomplete.add(n)}
 }
 let bundle=null,annex=null,cover=''
 async function release(){
  const current=worker
  worker=null
  reportScan=()=>{}
  if(current)await current.terminate()
 }
 function close(){
  if(closed)return
  closed=true
  signal.removeEventListener('abort',close)
  release().catch(()=>{})
  job.destroy().catch(()=>{})
 }
 async function start(){
  signal.throwIfAborted()
  if(worker)return
  await interruptible(ocr(f=>reportScan(f)).then(ready=>{
   if(closed)return ready.terminate()
   worker=ready
  }),signal)
  signal.throwIfAborted()
 }
 // Les réglages de la colonne N+1 sont spécifiques aux chiffres. Ne jamais
 // les appliquer au texte de la page, aux pages suivantes ou au lot suivant.
 async function budgetTable(page,n,framed,notify){
  const frame=framed?await sheetFrame(page,pdfjs.OPS):null
  const thumb=await landscape(page,1.25,frame)
  try{if(!hasGrid(thumb))return}
  finally{thumb.canvas.width=thumb.canvas.height=0}
  signal.throwIfAborted()
  const detail=await landscape(page,6,frame)
  try{
   await start()
   const table=await interruptible(readAnnex(detail,worker,signal,(i,k)=>
    notify('Vérification des chiffres du budget · lecture '+i+' sur '+k),!!frame),signal)
   if(table)annex={...table,page:n}
  }finally{
   detail.canvas.width=detail.canvas.height=0
   await release()
  }
 }
 signal.addEventListener('abort',close,{once:true})
 try{
  const doc=await job.promise
  const count=doc.numPages
  if(!count||count>1000)throw Error('Choisissez un document de 1 à 1 000 pages. Pour un dossier plus long, séparez les PDF.')
  if(selection){
   if(!Array.isArray(selection)||!selection.length||selection.length>batchSize||selection.some(n=>!Number.isInteger(n)||n<1||n>count))throw Error('Sélection de pages invalide.')
   const first=await doc.getPage(1)
   cover=lines((await first.getTextContent()).items)
   bundle=collectionKind(cover)
   first.cleanup()
  }
  const targets=selection||Array.from({length:count},(_,i)=>i+1)
  const batches=Math.ceil(targets.length/batchSize)
  const masked=new Set(imageCopy&&!selection?file.maskedPages:[])
  // Seul le moteur OCR est renouvelé par lot. Les alertes, le texte et les
  // coordonnées restent indexés sur le document entier, y compris à la jonction.
  for(let offset=0;offset<targets.length;offset+=batchSize){
   const end=Math.min(offset+batchSize,targets.length)
   const prefix=batches>1?'Lot '+(offset/batchSize+1)+' sur '+batches+' · ':''
   let characters=0
   for(let index=offset;index<end;index++){
    signal.throwIfAborted()
    const n=targets[index]
    let fraction=0
    const notify=(label,f=0)=>{
     if(closed)return
     if(Number.isFinite(f))fraction=Math.max(fraction,Math.min(f,1))
     progress(prefix+label,(index+fraction)/targets.length,n,count)
    }
    notify('Récupération du texte du PDF')
    const page=await doc.getPage(n)
    try{
     // Une couche de texte défectueuse peut encore avoir un rendu lisible.
     // Essayer la reconnaissance visuelle et signaler la page pour relecture.
     let content
     try{content=await page.getTextContent()}
     catch{signal.throwIfAborted();incomplete.add(n);content={items:[]}}
     let text=lines(content.items)
     if(n===1)bundle=collectionKind(text)
     positions[n-1]=layout(content.items)
     const targets=[]
     const native=textMaskHints(page,content,targets)
     if(targets.length)privateTargets.set(n,targets)
     if(native.length)maskHints.set(n,native)
     // Les anciennes copies de consultation ont une légende en texte natif
     // mais les chiffres et les votes sont dans l'image placée en dessous.
     const reproduction=/reproduction de la page source\s*\/\s*consultation interne/i.test(text)
     const extract=/extrait de la page source\s*\/\s*consultation interne/i.test(text)
     if(masked.has(n)||extract||reproduction||text.replace(/\s+/g,'').length<32){
      if(bundle==='invitation'&&!annex&&page.view[2]>page.view[3]){
       notify('Recherche du tableau de l’annexe 2')
       try{await budgetTable(page,n,reproduction,notify)}
       catch{signal.throwIfAborted();incomplete.add(n)}
      }
      signal.throwIfAborted()
      scans++
      // Une résolution peut continuer sur la page suivante. Une modification
      // de la page précédente peut donc changer le mode de lecture de celle-ci.
      const previous=pages[n-2]?.replace(/\s+/g,' ')||''
      const continuation=(imageCopy||extract||reproduction)&&/arrêtée? à la somme de [\d ,]+€/i.test(previous)
      const key=!selection&&imageCopy&&copyPageKey(file,n)
      const saved=key&&scanResults.get(key)
      if(saved&&saved.continuation===continuation){
       text=saved.text
       if(saved.partial)incomplete.add(n)
       if(saved.hints)maskHints.set(n,structuredClone(saved.hints))
       if(saved.targets)privateTargets.set(n,structuredClone(saved.targets))
       if(saved.ink)signatures.set(n,structuredClone(saved.ink))
       notify('Page inchangée · lecture conservée',1)
      }else{
       notify('Préparation du scan pour la lecture')
       const canvas=document.createElement('canvas')
       try{
        await render(doc,n,canvas,2200)
        signal.throwIfAborted()
        inspectInk(canvas,n)
        if(!worker)notify('Chargement du modèle de français')
        await start()
        reportScan=f=>notify(masked.has(n)?'Vérification de la page masquée':'Reconnaissance du scan en français',f)
        reportScan(0)
        if(continuation)await interruptible(worker.setParameters({tessedit_pageseg_mode:'11'}),signal)
        const result=await interruptible(worker.recognize(canvas,{},{text:true,tsv:true}),signal)
        if(continuation)await interruptible(worker.setParameters({tessedit_pageseg_mode:'6'}),signal)
        if(result.data.text.trim().length>text.trim().length){
         text=result.data.text
         positions[n-1]=[]
         const scanTargets=[]
         const hints=scanMaskHints(result.data.tsv,canvas.width,canvas.height,scanTargets)
         if(hints.length){
          maskHints.set(n,hints)
          if(scanTargets.length)privateTargets.set(n,scanTargets)
          else privateTargets.delete(n)
         }
        }
        const partial=result.data.confidence<55||!text.trim()
        if(key&&!incomplete.has(n)&&!signal.aborted){
         scanResults.set(key,structuredClone({continuation,text,partial,hints:maskHints.get(n),
          targets:privateTargets.get(n),ink:signatures.get(n)}))
        }
        if(partial)incomplete.add(n)
       }catch{
        signal.throwIfAborted()
        incomplete.add(n)
        await release()
       }finally{canvas.width=canvas.height=0;reportScan=()=>{}}
      }
     }else{
      // Une page avec texte sélectionnable peut aussi contenir un paraphe
      // collé en image ou dessiné. Ne pas lancer l'OCR pour cette recherche.
      notify('Recherche de signatures manuscrites')
      const sheet=document.createElement('canvas')
      try{
       await render(doc,n,sheet,1600)
       signal.throwIfAborted()
       inspectInk(sheet,n)
      }catch{signal.throwIfAborted();incomplete.add(n)}
      finally{sheet.width=sheet.height=0}
     }
     if(n===1&&(imageCopy||!bundle))bundle=collectionKind(text)
     characters+=text.length
     if(characters>600000)throw Error('Plus de 600 000 caractères dans un lot. Séparez le document avant de relancer la lecture.')
     pages[n-1]=text
     if(index===end-1)notify(end===targets.length?'Lecture terminée':'Lot terminé',1)
    }finally{page.cleanup()}
   }
   await release()
   if(end<targets.length){
    await doc.cleanup()
    await new Promise(resolve=>setTimeout(resolve,0))
   }
  }
  signal.throwIfAborted()
  return {pages:Array.from({length:pages.length},(_,i)=>pages[i]||''),positions,maskHints,privateTargets,signatures,count,scans,annex,bundle,selection,cover,
   // Une copie réimportée depuis le disque peut avoir perdu la correspondance
   // de ses pages. Aucune déduction entre deux pages dans ce cas.
   originalPages:file.originalPages??(imageCopy?[]:undefined),partial:incomplete.size>0||targets.length<count,incomplete:[...incomplete],close}
 }catch(e){close();signal.throwIfAborted();throw e}
}
export async function previewPage(file,n,signal,edge=1500){
 const pdfjs=await import('./recognition/pdf.js')
 pdfjs.GlobalWorkerOptions.workerSrc=workerUrl('pdf.worker.js')
 const job=pdfjs.getDocument({data:new Uint8Array(await file.arrayBuffer()),useWasm:false,wasmUrl:local(''),isEvalSupported:false,useWorkerFetch:false,disableFontFace:true,enableXfa:false,maxImageSize:24000000,verbosity:0})
 const cancel=()=>job.destroy().catch(()=>{})
 signal.addEventListener('abort',cancel,{once:true})
 try{
  signal.throwIfAborted()
  const doc=await job.promise
  const canvas=document.createElement('canvas')
  const size=await render(doc,n,canvas,edge)
  canvas.dataset.pdfWidth=size.width
  return canvas
 }finally{signal.removeEventListener('abort',cancel);cancel()}
}
