// Une page de tableau dense, incorporée une seule fois dans le PDF source.
// Dans la copie, chacune des 139 pages doit avoir sa propre image masquée.
const assert=require('node:assert/strict')
const {chromium}=require('playwright')
const {PDFDocument}=require('pdf-lib')

;(async()=>{
 const browser=await chromium.launch({channel:'chrome',headless:true})
 try{
  const context=await browser.newContext({serviceWorkers:'block'})
  const origin='http://127.0.0.1/',unexpected=[]
  const assets=['i18n.js','collective-pdf.js','recognition/pdf.js','recognition/pdf.worker.js']
  await context.route('**/*',route=>{
   const url=route.request().url()
   if(url===origin)return route.fulfill({contentType:'text/html',body:'<!doctype html><input type="file">'})
   const name=assets.find(name=>url===origin+name)
   if(name)return route.fulfill({contentType:'text/javascript',path:'public/assets/'+name})
   unexpected.push(url)
   return route.abort()
  })
  const page=await context.newPage()
  await page.goto(origin)
  const data=await page.evaluate(()=>{
   const canvas=document.createElement('canvas')
   canvas.width=1000
   canvas.height=1400
   const ctx=canvas.getContext('2d')
   ctx.fillStyle='white'
   ctx.fillRect(0,0,1000,1400)
   ctx.font='15px Arial'
   ctx.fillStyle='black'
   for(let y=36;y<1380;y+=22){
    ctx.fillText('Poste de charges '+y+'    Facture fictive',24,y)
    for(let i=0;i<6;i++)ctx.fillText((i+1)*y+',00 EUR',300+i*115,y)
   }
   return canvas.toDataURL('image/jpeg',.95).split(',')[1]
  })
  const input=await PDFDocument.create()
  const image=await input.embedJpg(Buffer.from(data,'base64'))
  for(let i=1;i<=139;i++){
   const sheet=input.addPage([500,700])
   sheet.drawImage(image,{x:0,y:0,width:500,height:700})
  }
  const buffer=Buffer.from(await input.save())
  assert(buffer.length<20*1024*1024)
  await page.locator('input').setInputFiles({name:'Tableau.pdf',mimeType:'application/pdf',buffer})
  const report=await page.evaluate(async()=>{
   const {openCollectivePdf}=await import('./collective-pdf.js')
   const source=await openCollectivePdf(document.querySelector('input').files[0])
   const pages=Array.from({length:source.count},(_,i)=>i+1)
   const masks=new Map([[1,[[.1,.1,.25,.25]]],[139,[[.1,.1,.25,.25]]]])
   const original=HTMLCanvasElement.prototype.toBlob
   let images=0,compact=0
   HTMLCanvasElement.prototype.toBlob=function(cb,type,q){
    images++
    original.call(this,b=>{
     if(q===.73)compact+=b.size
     cb(b)
    },type,q)
   }
   try{
    const copy=await source.build(pages,undefined,masks)
    const first=images
    const reader=await openCollectivePdf(copy)
    for(const n of [1,139]){
     const cv=await reader.render(n,700)
     if(cv.getContext('2d').getImageData(80,115,1,1).data[0]>10)throw Error('Masque perdu')
    }
    reader.close()
    const same=await source.build(pages,undefined,masks)
    if(images!==first||same.size!==copy.size)throw Error('Reconstruction inutile')
    masks.set(67,[[.2,.1,.7,.5]])
    const edit=await source.build(pages,undefined,masks)
    const check=await openCollectivePdf(edit)
    const cv=await check.render(67,700)
    check.close()
    return {compact,bytes:copy.size,count:reader.count,first,changed:images-first,
     black:cv.getContext('2d').getImageData(200,190,1,1).data[0],pages:edit.maskedPages}
   }finally{HTMLCanvasElement.prototype.toBlob=original;source.close()}
  })
  assert.deepEqual(unexpected,[])
  assert.equal(report.count,139)
  assert(report.compact>20*1024*1024,'Le tableau doit dépasser le deuxième réglage fixe')
  assert(report.bytes<=20*1024*1024)
  assert(report.black<10)
  assert.deepEqual(report.pages,[1,67,139])
  assert(report.changed>0&&report.changed<8,'Seule la page modifiée doit être réencodée')
  console.log('Copie dense · 139 pages · JPEG à 0,73',report.compact,'octets · PDF final',report.bytes,'octets · encodages après correction',report.changed)
 }finally{await browser.close()}
})().catch(err=>{console.error(err);process.exitCode=1})
