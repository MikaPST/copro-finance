import {t as l10n} from './i18n.js'
// Annexe 2 ICS en paysage. Ne lire la colonne N+1 qu'avec la grille et l'intitulé de cette édition.
// Aucune somme attendue n’est fournie au lecteur.
import {category} from './syndic-tables.js'
import {decimal} from './document-analysis.js'
import {amountInCents} from './expense-form.js'

const canvas=(width,height)=>{
 const c=document.createElement('canvas')
 c.width=width;c.height=height
 const g=c.getContext('2d',{willReadFrequently:true})
 g.fillStyle='white';g.fillRect(0,0,width,height)
 return g
}
// Dans une reproduction collective, la feuille originale peut être encadrée
// d'une légende et de marges. Recaler seulement une image A4 unique et droite.
export async function sheetFrame(page,ops){
 const {fnArray,argsArray}=await page.getOperatorList()
 const images=fnArray.map((f,i)=>f===ops.paintImageXObject?i:-1).filter(i=>i>=0)
 if(images.length!==1)return null
 let i=images[0]-1
 if(fnArray[i]===ops.dependency)i--
 if(fnArray[i]!==ops.transform)return null
 const [w,b,c,h,x,y]=argsArray[i],width=page.view[2],height=page.view[3]
 if(b||c||x<0||y<0||w<width*.6||h<height*.6||x+w>width+1||y+h>height+1||Math.abs(w/h-842/595)>.02)return null
 return {w,h,x,top:height-y-h}
}
export async function landscape(page,scale,frame=null){
 const viewport=page.getViewport({scale,rotation:0})
 const g=canvas(Math.ceil(frame?842*scale:viewport.width),Math.ceil(frame?595*scale:viewport.height))
 const transform=frame?[842/frame.w,0,0,595/frame.h,-frame.x*scale*842/frame.w,-frame.top*scale*595/frame.h]:undefined
 await page.render({canvasContext:g,viewport,transform}).promise
 return g
}
export function hasGrid(g){
 const {width:w,height:h}=g.canvas
 if(Math.abs(w/h-842/595)>.02)return false
 const pixels=g.getImageData(0,0,w,h).data
 for(const x of [166,214,262,310,358,406,531,579,627,675,723,771]){
  const ix=Math.round(w*x/842)
  let hits=0
  for(let y=.36*h|0;y<.61*h;y++){
   for(let j=ix-2;j<=ix+2;j++)if(pixels[(y*w+j)*4]<200){hits++;break}
  }
  if(hits<h*.16)return false
 }
 return true
}
const codes=['601','602','603','604','611','613','614','615','616','627','6211','6212','6213','6222']
const centers=[241,248,255,262,281,287,294,300,306,326,333,339,346,352,365]
function column(g){
 const out=canvas(330,1680)
 for(const [i,y] of centers.entries())out.drawImage(g.canvas,316*6,(y-3.1)*6,41*6,6.45*6,24,25+i*105,41*6*1.05,6.45*6*1.05)
 return out
}
function digits(g,pitch,ratio){
 // Les scans très encrés collent les chiffres. Espacer les caractères à chasse fixe avant une autre lecture.
 const out=canvas(330,1680)
 for(let i=0;i<centers.length;i++)for(let j=0;j<8;j++){
  const end=279-pitch*(j>=2?j+.5:j)
  out.drawImage(g.canvas,end-pitch,i*105+18,pitch,51,285-30*j,i*105+18,24,51)
 }
 const scaled=canvas(out.canvas.width*ratio,out.canvas.height)
 scaled.drawImage(out.canvas,0,0,scaled.canvas.width,scaled.canvas.height)
 return scaled.canvas
}
function threshold(g,k){
 const out=canvas(330,1680)
 const img=g.getImageData(0,0,330,1680)
 for(let j=0;j<img.data.length;j+=4)img.data[j]=img.data[j+1]=img.data[j+2]=img.data[j]<k?0:255
 out.putImageData(img,0,0)
 return out.canvas
}
// Accepter seulement un assemblage unique de lectures observées, sans calculer de valeur manquante par différence.
export function reconcile(readings){
 const sets=centers.map((_,i)=>{
  const votes=new Map()
  for(const vector of readings){
   const n=vector[i]
   if(Number.isSafeInteger(n)&&n>=0)votes.set(n,(votes.get(n)||0)+1)
  }
  return [...votes].filter(([,count])=>count>=2).sort((a,b)=>b[1]-a[1])
 })
 const total=sets.pop()
 if(!total.length||total[0][1]<2||total[0][1]===(total[1]?.[1]||0))return null
 const target=total[0][0]
 if(!target||sets.some(s=>!s.length))return null
 const combinations=new Map([[0,[]]])
 for(const candidates of sets){
  // Une majorité absolue reste prioritaire. Le contrôle ne doit pas la remplacer par une valeur minoritaire.
  const set=candidates[0][1]>readings.length/2?candidates.slice(0,1):candidates
  const next=new Map()
  for(const [sum,series] of combinations){
   for(const [value] of set){
    const n=sum+value
    if(n>target)continue
    next.set(n,series&&!next.has(n)?[...series,value]:null)
    if(next.size>45000)return null
   }
  }
  combinations.clear()
  for(const entry of next)combinations.set(...entry)
 }
 const values=combinations.get(target)
 return values?{values,target}:null
}
export async function readAnnex(g,worker,signal,progress,framed=false){
 const heading=canvas(1170,152)
 heading.drawImage(g.canvas,32*6,135*6,195*6,152,0,0,1170,152)
 await worker.setParameters({tessedit_char_whitelist:'',tessedit_pageseg_mode:7})
 const title=(await worker.recognize(heading.canvas)).data.text.replace(/\s+/g,'')
 if(!/annexe2/i.test(title))return null
 const sheet=column(g)
 const readings=[]
 const configs=[0,130,175,180,185,[17.35,.75],[17.6,.75],[17.35,.85],[17.6,.96]]
 // La réduction des reproductions épaissit les chiffres. Varier contraste et
 // espacement sur cette famille de scans, toujours avec le même contrôle de somme.
 if(framed)configs.push([17.35,.72],[17.6,.80],[17.6,.7,100],[17.6,.7,110],[17.6,.7,120],[17.6,.9,100])
 for(const [i,mode] of configs.entries()){
  signal.throwIfAborted()
  progress(i+1,configs.length)
  const split=Array.isArray(mode)
  const image=split?digits(mode[2]?threshold(sheet,mode[2]).getContext('2d'):sheet,...mode):mode?threshold(sheet,mode):sheet.canvas
  await worker.setParameters({tessedit_char_whitelist:split?'0123456789':'0123456789.,-',tessedit_pageseg_mode:6})
  const lines=(await worker.recognize(image)).data.text.trim().split(/\n+/).map(v=>v.replace(/\s+/g,''))
  if(lines.length!==centers.length)continue
  readings.push(lines.map(s=>split?/^\d{3,10}$/.test(s)?Number(s):null:/^\d+[.,]\d\d$/.test(s)?amountInCents(s):null))
 }
 const match=reconcile(readings)
 return {match,readings}
}
export function proposeAnnex(annex,names,ex,date){
 if(!annex?.match||!date||date<ex.start||date>ex.end)return null
 const {values,target}=annex.match
 const items=codes.map((code,i)=>({category:category(code,names),amount:decimal(values[i]),page:annex.page}))
 const uncertain=codes.filter((code,i)=>annex.readings.some(v=>v[i]!==values[i]))
 return {type:'budget',date,version:'Initial',items,total:decimal(target),sourcePage:annex.page,
  note:`${l10n("Annexe 2 · colonne N+1 · p.")} ${annex.page}${l10n(". Confirmez la période, l’ordre des postes et les montants sur le scan.")} ${uncertain.length} ${l10n("postes ont nécessité une comparaison des lectures.")}`,uncertain}
}
