// node tests/document-batches.mjs · Node 24, sans navigateur ni PDF du syndic.
import assert from 'node:assert/strict'
import {registerHooks} from 'node:module'
import {readPdf} from '../public/assets/document-reader.js'
import {imagePdf,openCollectivePdf} from '../public/assets/collective-pdf.js'
import {analyzePdf} from '../public/assets/syndic-review.js'
import {pageAlerts} from '../public/assets/collective-review.js'
import {prepareRedactions} from '../public/assets/redaction-memory.js'

// Seuls PDF.js et Tesseract sont simulés. Le lecteur importe ces deux modules
// à la demande. Ses traitements métier et son découpage restent ceux du portail.
const engine=name=>new URL('../public/assets/recognition/'+name,import.meta.url).href
const doubles=new Map([
 [engine('pdf.js'),'export const GlobalWorkerOptions={},AnnotationMode={},fixture={}; export const getDocument=()=>fixture.open()'],
 [engine('tesseract.esm.min.js'),'export default {}']
])
const hooks=registerHooks({
 load(url,context,next){
  if(!doubles.has(url))return next(url,context)
  return {format:'module',source:doubles.get(url),shortCircuit:true}
 }
})
const {fixture}=await import('../public/assets/recognition/pdf.js')
const {default:tesseract}=await import('../public/assets/recognition/tesseract.esm.min.js')
hooks.deregister()
globalThis.document={
 createElement(){return {
  getContext(){return {canvas:this,drawImage(){},save(){},restore(){},fillRect(){},resetTransform(){},
   getImageData(){return {data:new Uint8Array(0)}}}},
  toBlob(cb){cb(new Blob(['image fictive'],{type:'image/jpeg'}))}
 }}
}
const exercise={id:'2040-2041',start:'2040-10-01',end:'2041-09-30'}
const texts={
 1:'Procès-verbal de l’assemblée générale du 20 octobre 2040',
 25:'Vote du budget du 01/10/2040 au 30/09/2041 arrêté à la somme de 1 200,00 €',
 26:'Résolution adoptée par les membres de la copropriété.',
 51:'Société TEST représentée par Monsieur EXEMPLE dûment habilité.',
 139:'Monsieur EXEMPLE\n10 rue du Test\n01000 Ville'
}
const text=n=>texts[n]||'Extrait neutre pour contrôle du document de démonstration '+n
const range=(count,first=1)=>Array.from({length:count},(_,i)=>i+first)

function scenario({count=139,native=false,copy=true,fail,low,cancel,unreadable,line}={}){
 // L’en-tête du générateur réel identifie une copie. Le double fournit les pages.
 const file=copy?imagePdf(count).file():new Blob()
 if(copy){
  file.maskedPages=[26,51,139].filter(n=>n<=count)
  file.originalPages=range(count,10)
 }
 const controller=new AbortController()
 const events=[],scans=[],modes=new Map()
 const stats={opened:0,ended:0,peak:0,cleaned:0,closed:0}
 fixture.open=()=>({
  promise:Promise.resolve({
   numPages:count,
   async getMetadata(){return {info:{}}},
   async cleanup(){stats.cleaned++},
   async getPage(n){
    assert(n>=1&&n<=count)
    return {
     objs:[],commonObjs:[],async getAnnotations(){return []},
     view:[0,0,500,700],
     getViewport(){return {width:500,height:700,convertToViewportPoint:(x,y)=>[x,y]}},
     async getTextContent(){
      if(n===unreadable)throw Error('Texte PDF indisponible')
      return {items:native?[{str:line||text(n),transform:[12,0,0,12,10,10],width:80}]:[]}
     },
     render({canvasContext}){
      canvasContext.canvas.page=n
      return {promise:Promise.resolve()}
     },
     cleanup(){}
    }
   }
  }),
  async destroy(){stats.closed++}
 })
 tesseract.createWorker=async(language,mode,{logger})=>{
  stats.opened++
  stats.peak=Math.max(stats.peak,stats.opened-stats.ended)
  let segmentation='6'
  return {
   async setParameters(params){segmentation=params.tessedit_pageseg_mode},
   async terminate(){stats.ended++},
   async recognize({page:n}){
    scans.push(n)
    modes.set(n,segmentation)
    // Même si le moteur renvoie un taux plus faible, la barre ne doit pas reculer.
    logger({status:'recognizing text',progress:.6})
    logger({status:'recognizing text',progress:.25})
    if(n===cancel){
     setTimeout(()=>controller.abort(),0)
     return new Promise(()=>{}) // Tesseract arrêté sans réponse
    }
    if(n===fail)throw Error('Échec OCR simulé')
    return {data:{text:text(n),confidence:n===low?30:99,tsv:''}}
   }
  }
 }
 async function read(selection=null,input=file){
  events.length=0
  const report=(label,fraction,n,total)=>events.push({label,fraction,n,total})
  const pdf=await readPdf(input,report,controller.signal,selection)
  try{
   assert(events.every(({fraction,total},i)=>total===count&&fraction>=0&&fraction<=1&&
    (!i||fraction>=events[i-1].fraction)))
   assert.equal(events.at(-1).fraction,1)
   assert.equal(pdf.count,count)
   assert.equal(stats.opened,stats.ended)
   assert(stats.peak<=1)
   return pdf
  }finally{pdf.close()}
 }
 return {read,events,stats,scans,modes}
}

const full=scenario()
const pdf=await full.read()
assert.equal(pdf.scans,139)
assert.equal(pdf.partial,false)
assert.equal(pdf.selection,null)
assert.equal(pdf.bundle,'minutes')
assert.deepEqual(full.scans,range(139))
assert.deepEqual(full.stats,{opened:6,ended:6,peak:1,cleaned:5,closed:1})
for(const end of [25,50,75,100,125,139]){
 const event=full.events.findLast(e=>e.n===end)
 assert.equal(event.fraction,end/139)
 assert(event.label.includes('Lot '+Math.ceil(end/25)+' sur 6'))
}
for(const n of [26,51,139])assert(full.events.some(e=>e.n===n&&e.label.includes('Vérification de la page masquée')))
assert.equal(full.modes.get(26),'11')
assert.equal(full.modes.get(27),'6')
const votes=doc=>analyzePdf(doc,'fictif.pdf',exercise,[],[]).decisions.map(d=>[d.amount,d.page,d.decisionPage])
assert.deepEqual(votes(pdf),[[120000,25,26]])
const separated=pdf.originalPages.map((n,i)=>i<25?n:n+1)
assert.deepEqual(votes({...pdf,originalPages:separated}),[])
const alerts=await prepareRedactions(pdf,pageAlerts(pdf))
assert(alerts.get(51).signal)
// Une adresse exige un masque, même sur la dernière page du dernier lot.
// Elle n'impose plus le retrait de toute la page et ne peut pas être apprise.
const recipient=alerts.get(139)
assert.equal(recipient.code,'recipient')
assert(recipient.requiresMask&&!recipient.fixed&&!recipient.signal)

const partial=await scenario({fail:75,low:51}).read()
assert.equal(partial.partial,true)
assert.deepEqual(partial.incomplete,[51,75])
assert.equal((await prepareRedactions(partial,pageAlerts(partial))).get(51).signal,undefined)
assert.equal(partial.pages[138],text(139))

const mixed=scenario({native:true})
await mixed.read()
assert.deepEqual(mixed.scans,[26,51,139])
const native=await scenario({count:201,native:true,copy:false}).read()
assert.equal(native.scans,0)
assert.equal(native.pages.at(-1),text(201))
const fallback=scenario({count:52,native:true,copy:false,unreadable:51})
const recovered=await fallback.read()
assert.deepEqual(fallback.scans,[51])
assert.deepEqual(recovered.incomplete,[51])
assert.equal(recovered.pages[50],text(51))
assert.equal(recovered.pages[51],text(52))
// La densité est contrôlée par lot. Une lecture tronquée ne doit jamais
// passer pour un document complet.
const dense=await scenario({count:51,native:true,copy:false,line:'X'.repeat(12000)}).read()
assert.equal(dense.pages.join('').length,612000)
await assert.rejects(scenario({count:25,native:true,copy:false,line:'X'.repeat(25000)}).read(),/600 000/)
await assert.rejects(scenario({count:1001,copy:false}).read(),/1 000 pages/)
const selection=await scenario({native:true,copy:false}).read(range(25,25))
assert.equal(selection.partial,true)
assert.equal(selection.bundle,'minutes')
assert.equal(selection.pages[0],'')
assert.equal(selection.pages[24],text(25))
assert.equal(selection.pages[48],text(49))
await assert.rejects(scenario().read(range(26)),/Sélection/)
const interrupted=scenario({cancel:28})
await assert.rejects(interrupted.read(),{name:'AbortError'})
assert.equal(interrupted.scans.at(-1),28)
assert.deepEqual(interrupted.stats,{opened:2,ended:2,peak:1,cleaned:1,closed:1})

// Le lecteur doit conserver les résultats, y compris les alertes et les
// incertitudes, seulement pour l'image exacte dans la même relecture.
const again=scenario({count:139,low:12})
const source=await openCollectivePdf(new Blob(['source fictive']))
const numbers=range(139)
const original=await source.build(numbers)
const before=await again.read(null,original)
assert.equal(again.scans.length,139)
again.scans.length=0
const same=await again.read(null,await source.build(numbers))
assert.deepEqual(again.scans,[])
assert.deepEqual(same.incomplete,[12])
assert.deepEqual(pageAlerts(same),pageAlerts(before))
const masks=new Map([[67,[[.1,.1,.4,.5]]]])
const corrected=await source.build(numbers,undefined,masks)
await again.read(null,corrected)
assert.deepEqual(again.scans,[67])
// Modifier le montant de la résolution change la segmentation de la page 26,
// même si son image est inchangée et si elle ouvre le lot suivant.
again.scans.length=0
texts[25]='Page masquée'
masks.set(25,[[.2,.3,.9,.9]])
const revised=await source.build(numbers,undefined,masks)
const reviewed=await again.read(null,revised)
assert.deepEqual(again.scans,[25,26])
assert.equal(again.modes.get(26),'6')
assert.deepEqual(votes(reviewed),[])
again.scans.length=0
await again.read([51],revised)
assert.deepEqual(again.scans,[51])
source.close()
again.scans.length=0
await again.read(null,revised)
assert.deepEqual(again.scans,numbers)
const failed=scenario({count:3,fail:2})
const fresh=await openCollectivePdf(new Blob(['autre source']))
const retry=await fresh.build([1,2,3])
await failed.read(null,retry)
await failed.read(null,retry)
assert.deepEqual(failed.scans,[1,2,3,2])
fresh.close()
console.log('Lecture par lots · 139 scans fictifs, progression, votes, alertes, sélection et annulation vérifiés.')
