// Encre et traces artificielles. Aucune signature ni pièce de résidence.
import assert from 'node:assert/strict'
import {signatureZones} from '../public/assets/pdf-signature.js'
import {pageAlerts,checkCopyAlerts} from '../public/assets/collective-review.js'
import {prepareRedactions} from '../public/assets/redaction-memory.js'

const width=1130,height=1600
const data=new Uint8ClampedArray(width*height*4).fill(255)
const rect=(x,y,w,h,shade=0)=>{
 for(let j=y;j<y+h;j++)for(let i=x;i<x+w;i++){
  const k=4*(j*width+i)
  data[k]=data[k+1]=data[k+2]=shade
 }
}
const read=()=>signatureZones(data,width,height)
for(let i=0;i<5;i++){
 rect(40,140+i*65,1000,2)
 rect(40+i*250,140,2,260)
}
rect(50,600,220,72)
rect(300,600,75,64)
rect(50,718,490,2)
// Petit insigne rond en pied de page.
for(let n=0;n<360;n++){
 const a=n*Math.PI/180
 rect(885+Math.round(22*Math.cos(a)),1490+Math.round(20*Math.sin(a)),2,2)
}
assert.deepEqual(read(),[],'tableau, filet, petits motifs et masques')
function trace(x,y,shade){
 for(let i=0;i<2500;i++){
  const a=i/2500*6*Math.PI
  rect(x+Math.round(8*a+21*Math.cos(a)),y+Math.round(25*Math.sin(a)),3,3,shade)
 }
}
trace(200,850,50)
trace(730,850,183)
const ink=read()
assert.equal(ink.length,2,'deux tracés distincts dont un pâle')
for(const [i,x] of [200,730].entries()){
 const [l,t,r,b]=ink[i]
 assert(l>=0&&t>=0&&r<=1&&b<=1&&l*width<x&&r*width>x+160&&t*height<825&&b*height>875)
}
const hint=[.08,.14,.24,.18]
const pdf={pages:['Fourniture collective','Votre quote-part'],signatures:new Map([[1,ink],[2,ink]]),maskHints:new Map([[1,[hint]]])}
const alerts=await prepareRedactions(pdf,pageAlerts(pdf))
assert.equal(alerts.get(1).code,'signature')
assert.equal(alerts.get(1).ink,2)
assert.deepEqual(alerts.get(1).zones,[...ink,hint])
assert.equal(alerts.get(1).signal,undefined,'une signature ne devient jamais une règle de classement')
assert.equal(alerts.get(2).fixed,true,'la pièce individuelle reste bloquée')
const before=new Map([[7,alerts.get(1)]])
const pending=warning=>checkCopyAlerts({alerts:new Map([[1,warning]])},{kept:[7]},new Map([[7,'signature']]),[],before)
const original=alerts.get(1)
assert.equal(pending(original).size,0)
assert.equal(pending({...original,zones:[ink[1],ink[0],hint]}).size,0)
assert.equal(pending({...original,zones:[ink[0],ink[0],hint]}).size,1)
assert.equal(pending({...original,zones:[ink[0],ink[1],[.48,.14,.64,.18]]}).size,1)
assert.equal(pending({...original,other:'votes'}).size,1)
assert.equal(pending(alerts.get(2)).size,1)
for(const [x,y,u,v] of ink)rect(Math.floor(x*width),Math.floor(y*height),Math.ceil((u-x)*width),Math.ceil((v-y)*height))
assert.deepEqual(read(),[],'un aplat noir sur la copie ne redéclenche aucune alerte')
console.log('Signatures · grille, motifs, double tracé, contraste, masquage, conflit et relecture OK')
