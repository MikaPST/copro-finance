// Test local, sans portail, base ni document réel. Le navigateur ne reçoit que
// les modules autorisés et le PDF synthétique assemblé en mémoire.
const assert=require('node:assert/strict')
const {chromium}=require('playwright')
const {PDFDocument,PDFName,PDFString,degrees,rgb}=require('pdf-lib')

async function fixture(confidential){
 const pdf=await PDFDocument.create()
 const ctx=pdf.context
 pdf.setAuthor('PRIVE-AUTEUR')
 pdf.setTitle('PRIVE-TITRE')
 await pdf.attach(Buffer.from('PRIVE-CONTENU'),'PRIVE-ANNEXE.txt')
 pdf.catalog.set(PDFName.of('AcroForm'),ctx.obj({Fields:[],SigFlags:3}))
 const cover=pdf.addPage([310,510])
 cover.drawText('PRIVE-DESTINATAIRE',{x:30,y:450,size:18})
 const plan=pdf.addPage([360,600])
 plan.setRotation(degrees(90))
 plan.drawRectangle({x:0,y:0,width:360,height:600,color:rgb(0,.35,.7)})
 const page=pdf.addPage([410,530])
 page.drawText('Compte rendu collectif',{x:30,y:460,size:20})
 page.drawText(confidential,{x:40,y:48,size:15})
 page.drawText('PRIVE-INVISIBLE',{x:80,y:410,size:20,opacity:0})
 // Le contenu de l’annotation reste privé. Seul le carré vert doit subsister.
 const appearance=ctx.flateStream('0 0.6 0 rg 0 0 40 40 re f',{Type:'XObject',Subtype:'Form',BBox:[0,0,40,40]})
 const note=ctx.obj({Type:'Annot',Subtype:'Square',Rect:[185,245,225,285],Contents:PDFString.of('PRIVE-NOTE'),AP:{N:ctx.register(appearance)}})
 page.node.addAnnot(ctx.register(note))
 const broken=pdf.addPage([490,580])
 const badImage=ctx.stream(Uint8Array.of(0,5,7,9),{Type:'XObject',Subtype:'Image',Width:130,Height:130,
  ColorSpace:'DeviceRGB',BitsPerComponent:8,Filter:'DCTDecode'})
 broken.node.Resources().set(PDFName.of('XObject'),ctx.obj({Img1:ctx.register(badImage)}))
 broken.node.addContentStream(ctx.register(ctx.flateStream('q 130 0 0 130 50 50 cm /Img1 Do Q')))
 const marked=pdf.addPage([410,530])
 marked.drawText('PRIVE-TEXTE',{x:30,y:460,size:18})
 marked.node.addAnnot(ctx.register(ctx.obj({Type:'Annot',Subtype:'Redact',Rect:[30,450,190,490]})))
 // Une image défectueuse partagée ne doit jamais bloquer les autres pages.
 const repeat=pdf.addPage([490,580])
 repeat.node.Resources().set(PDFName.of('XObject'),broken.node.Resources().get(PDFName.of('XObject')))
 repeat.node.addContentStream(ctx.register(ctx.flateStream('q 130 0 0 130 50 50 cm /Img1 Do Q')))
 // Carré vert 50 × 50, JPEG 2000, sans aucune donnée du syndic.
 const jpeg=Buffer.from('AAAADGpQICANCocKAAAAFGZ0eXBqcDIgAAAAAGpwMiAAAAAtanAyaAAAABZpaGRyAAAAMgAAADIAAwcHAAAAAAAPY29scgEAAAAAABAAAAC6anAyY/9P/1EALwAAAAAAMgAAADIAAAAAAAAAAAAAADIAAAAyAAAAAAAAAAAAAwcBAQcBAQcBAf9SAAwAAAABAAUEBAAB/1wAE0BASEhQSEhQSEhQSEhQSEhQ/2QAJQABQ3JlYXRlZCBieSBPcGVuSlBFRyB2ZXJzaW9uIDIuNS40/5AACgAAAAAAMwAB/5PPtBQIhN5+H8PnCAHU0F/H1AgIj56dgICAgICAgICAgICAgICA/9k=','base64')
 const good=ctx.stream(jpeg,{Type:'XObject',Subtype:'Image',Width:50,Height:50,ColorSpace:'DeviceRGB',BitsPerComponent:8,Filter:'JPXDecode'})
 const photo=pdf.addPage([200,200])
 photo.node.Resources().set(PDFName.of('XObject'),ctx.obj({Img2:ctx.register(good)}))
 photo.node.addContentStream(ctx.register(ctx.flateStream('q 200 0 0 200 0 0 cm /Img2 Do Q')))
 return Buffer.from(await pdf.save()).toString('base64')
}

;(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true})
 try{
  const context=await browser.newContext()
  const requests=[]
  const origin='http://127.0.0.1/'
  const assets=['i18n.js','collective-pdf.js','redaction-memory.js','document-crypto.js','recognition/pdf.js','recognition/pdf.worker.js','recognition/openjpeg_nowasm_fallback.js']
  await context.route('**/*',route=>{
   const url=route.request().url()
   if(url===origin)return route.fulfill({contentType:'text/html',body:'<!doctype html><title>Test</title>'})
   const module=assets.find(path=>origin+path===url)
   if(module)return route.fulfill({contentType:'text/javascript',path:'public/assets/'+module})
   requests.push(url)
   return route.abort()
  })
  const page=await context.newPage()
  await page.goto(origin)
  const result=await page.evaluate(async ([data,alternative])=>{
   const {openCollectivePdf,reviewEdge}=await import('./collective-pdf.js')
   const {redactionKey}=await import('./redaction-memory.js')
   const file=new File([Uint8Array.from(atob(data),c=>c.charCodeAt(0))],'PRIVE-NOM.pdf',{type:'application/pdf'})
   const controller=new AbortController()
   const session=await openCollectivePdf(file,controller.signal)
   const rejected=async f=>{try{await f();return false}catch{return true}}
   const invalid=[]
   for(const list of [[],[0],[8],[2.5],[1,1],[2,1],[4],[5],[6]])invalid.push(await rejected(()=>session.build(list)))
   const frame=await session.render(7,300)
   const pixel=[...frame.getContext('2d').getImageData(150,150,1,1).data]
   const progress=[]
   const copy=await session.build([2,3],(i,n)=>progress.push([i,n]))
   const bytes=new Uint8Array(await copy.arrayBuffer())
   const repeat=new Uint8Array(await (await session.build([2,3])).arrayBuffer())
   const reopened=await openCollectivePdf(copy,controller.signal)
   const sample=async n=>{
    const canvas=await reopened.render(n,260)
    return [...canvas.getContext('2d').getImageData(canvas.width/2,canvas.height/2,1,1).data]
   }
   const colors=[await sample(1),await sample(2)]
   reopened.close()
   // Deux originaux qui diffèrent seulement sous les masques doivent
   // produire deux fichiers strictement identiques, même après compression.
   const altFile=new File([Uint8Array.from(atob(alternative),c=>c.charCodeAt(0))],'autre.pdf')
   const alt=await openCollectivePdf(altFile,controller.signal)
   const other=new Uint8Array(await (await alt.build([2,3])).arrayBuffer())
   // Les PDF reconstruits contiennent des images JPEG. Comparer les pixels
   // à l'ouverture, puis après affichage de vignettes dans un autre lecteur.
   const recall=async (file,thumbs)=>{
    const pdf=await openCollectivePdf(file,controller.signal)
    try{
     if(thumbs)for(const n of [1,2]){const thumb=await pdf.render(n,240);thumb.width=0}
     const cv=await pdf.render(2,reviewEdge)
     try{return await redactionKey({code:'identity',signal:'test'},cv)}
     finally{cv.width=0}
    }finally{pdf.close()}
   }
   const first=await recall(copy,false),again=await recall(copy,true)
   const changed=await recall(new File([other],'autre-copie.pdf'),true)
   const zones=new Map([[2,[[.25,.25,.6,.6],[.7,.1,.84,.16]]],[3,[[.04,.83,.94,.96]]]])
   for(const zone of [[0,0,1.1,1],[0,NaN,1,1],[.3,.5,.3,.9],[.7,.1,.3,.2]]){
    const invalidMask=new Map([[3,[zone]]])
    invalid.push(await rejected(()=>session.build([3],undefined,invalidMask)))
   }
   const masked=await session.build([2,3],undefined,zones)
   const hidden=new Uint8Array(await masked.arrayBuffer())
   const hiddenAlt=new Uint8Array(await (await alt.build([2,3],undefined,zones)).arrayBuffer())
   alt.close()
   const checkMasks=async file=>{
    const pdf=await openCollectivePdf(file,controller.signal)
    const colors=[]
    for(const n of [1,2]){
     const cv=await pdf.render(n,470)
     const sample=(x,y)=>[...cv.getContext('2d').getImageData(cv.width*x,cv.height*y,1,1).data]
     if(n===1)colors.push(sample(.49,.49),sample(.75,.13),sample(.1,.7))
     else colors.push(sample(.3,.9),sample(.5,.5))
    }
    pdf.close()
    return colors
   }
   const marked=await checkMasks(masked)
   // Simuler le dépassement sur la deuxième image. L'optimisation doit
   // redémarrer à la première page et garder la sélection complète.
   const proto=HTMLCanvasElement.prototype,original=proto.toBlob
   const passes=[]
   let images=0,compactCount,compactColors
   const compression=await openCollectivePdf(file,controller.signal)
   try{
    proto.toBlob=function(done,...options){
     if(++images===2)return done({type:'image/jpeg',size:20*1024*1024})
     return original.call(this,done,...options)
    }
    const compact=await compression.build([2,3],(i,n,smaller)=>passes.push([i,smaller]),zones)
    compactColors=await checkMasks(compact)
    const small=await openCollectivePdf(compact,controller.signal)
    compactCount=small.count
    small.close()
   }finally{proto.toBlob=original;compression.close()}
   // Aucune page ne doit disparaître silencieusement, même au dernier
   // réglage. Un échec de rendu ordinaire ne déclenche pas de compression.
   const limit=await openCollectivePdf(file)
   let attempts=0,overflow=false,broken=false
   try{
    proto.toBlob=function(done){attempts++;done({type:'image/jpeg',size:20*1024*1024})}
    try{await limit.build([2,3],undefined,zones)}
    catch(error){overflow=error.message.includes('20 Mio')}
    proto.toBlob=function(done){done(null)}
    try{await limit.build([2])}catch(error){broken=error.message.includes('Encodage impossible')}
    // Un refus ne doit ni imposer le mode compact ni invalider les images
    // de la dernière copie réussie quand on réduit la sélection.
    const settings=[]
    proto.toBlob=function(done,type,q){
     settings.push([Math.max(this.width,this.height),q])
     original.call(this,done,type,q)
    }
    await limit.build([2])
    const encode=proto.toBlob
    proto.toBlob=done=>done({type:'image/jpeg',size:20*1024*1024})
    if(!await rejected(()=>limit.build([1,2,3])))throw Error('Sélection trop volumineuse acceptée')
    proto.toBlob=encode
    await limit.build([2,3])
    if(settings.length!==2||settings.some(([edge,q])=>edge!==2200||q!==.89))
     throw Error('Perte de qualité ou réencodage après un refus')
   }finally{proto.toBlob=original;limit.close()}
   const stopped=await rejected(()=>session.build([1,2],()=>controller.abort()))
   const closed=await rejected(()=>session.render(1))
   const encoded=await new Promise(resolve=>{
    const reader=new FileReader()
    reader.onload=()=>resolve(reader.result.split(',')[1])
    reader.readAsDataURL(copy)
   })
   return {encoded,colors,invalid,pixel,progress,stopped,closed,passes,compactCount,attempts,overflow,broken,name:copy.name,signed:session.signed,copySigned:reopened.signed,
    marked,compactColors,maskedPages:masked.maskedPages,stable:!!first&&!!changed&&first===again&&first!==changed,
    different:other.length!==bytes.length||other.some((v,i)=>bytes[i]!==v),
    sanitized:hidden.length===hiddenAlt.length&&hidden.every((v,i)=>hiddenAlt[i]===v),
    same:bytes.length===repeat.length&&bytes.every((v,i)=>repeat[i]===v)}
  },await Promise.all([fixture('NOM ALPHA (432)'),fixture('NOM DELTA (97)')]))
  assert(result.different&&result.sanitized)
  assert(result.stable)
  assert.deepEqual(result.maskedPages,[1,2])
  for(const samples of [result.marked,result.compactColors]){
   for(const i of [0,1,3])assert(samples[i].slice(0,3).every(v=>v<10))
   assert(samples[2][2]>160&&samples[4][1]>130&&samples[4][0]<10)
  }
  assert.deepEqual(requests,[])
  assert.deepEqual(result.pixel,[20,150,90,255])
  assert(result.invalid.every(Boolean)&&result.closed&&result.stopped)
  assert(result.same&&result.signed&&!result.copySigned)
  assert.equal(result.name,'Copie collective.pdf')
  assert.deepEqual(result.progress,[[1,2],[2,2]])
  assert.deepEqual(result.passes,[[1,false],[0,true],[1,true],[2,true]])
  assert.equal(result.compactCount,2)
  assert(result.overflow&&result.broken&&result.attempts>=5&&result.attempts<=16)
  const bytes=Buffer.from(result.encoded,'base64')
  const pdf=await PDFDocument.load(bytes,{updateMetadata:false})
  assert.deepEqual(pdf.getPages().map(p=>p.getSize()),[{width:600,height:360},{width:410,height:530}])
  assert.doesNotMatch(bytes.toString('latin1'),/PRIVE-|\/(?:Info|Metadata|Annots|AcroForm|EmbeddedFiles|Font)\b/)
  assert.equal(bytes.toString('latin1').match(/\/Subtype \/Image\b/g).length,2)
  assert(result.colors[0][2]>160&&result.colors[1][1]>130&&result.colors[1][0]<10)
  console.log('Copie collective · masquage vérifié au pixel et à l’octet, compression, rotation, annotation, métadonnées et fonctionnement local OK')
 }finally{await browser.close()}
})().catch(err=>{console.error(err);process.exitCode=1})
