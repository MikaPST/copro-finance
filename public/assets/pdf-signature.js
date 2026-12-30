import {t as l10n} from './i18n.js'
// Détection visuelle locale. Le dessin est examiné à résolution constante,
// dans le même sens que l'aperçu. Aucune image ni donnée biométrique conservée.
const edge=1600
function components(data,width,height){
 const stride=width+2
 const ink=new Uint8Array(stride*(height+2))
 // Marge vide pour tester les huit voisins, y compris au bord du scan.
 for(let y=0,k=0;y<height;y++){
  let index=(y+1)*stride+1
  for(let x=0;x<width;x++,index++,k+=4){
   const shade=(data[k]*3+data[k+1]*6+data[k+2])
   if((2550-shade)*data[k+3]>330*255&&Math.max(data[k],data[k+1])-data[k+2]<47)ink[index]=1
  }
 }
 const found=[],stack=new Int32Array(width*height)
 const around=[-1,1,-stride-1,-stride,-stride+1,stride-1,stride,stride+1]
 for(let start=stride;start<ink.length-stride;start++){
  if(ink[start]!==1)continue
  let left=width,top=height,right=0,bottom=0,pixels=0,rows=0,cols=0
  let pending=1
  stack[0]=start
  ink[start]=2
  while(pending){
   const i=stack[--pending],x=i%stride-1,y=(i/stride|0)-1
   pixels++
   if(!ink[i-1])rows++
   if(!ink[i-stride])cols++
   if(x<left)left=x
   if(x>right)right=x
   if(y<top)top=y
   if(y>bottom)bottom=y
   for(let j=0;j<8;j++){
    const p=i+around[j]
    if(ink[p]===1){ink[p]=2;stack[pending++]=p}
   }
  }
  const w=right-left+1,h=bottom-top+1
  if(pixels<12||w<2||h<3)continue
  if(found.length>15000)return []
  found.push({x:left,y:top,w,h,pixels,rows,cols})
 }
 return found
}

// Cadres vides, grilles et aplats de masquage ont des côtés rectilignes.
// Écarter le cadre lui-même, sans ignorer les traits à l'intérieur.
function ruled(data,width,{x,y,w,h}){
 let horizontal=0,vertical=0
 for(let i=0;i<Math.min(3,Math.floor(h/2));i++){
  for(const yy of [y+i,y+h-i-1]){
   let sum=0
   for(let j=0;j<w;j++)if(data[((yy*width+x+j)*4)+1]<215)sum++
   if(sum>w*.86)horizontal++
  }
 }
 if(!horizontal)return false
 for(let i=0;i<Math.min(3,Math.floor(w/2));i++){
  for(const xx of [x+i,x+w-i-1]){
   let sum=0
   for(let j=0;j<h;j++)if(data[(((y+j)*width+xx)*4)+1]<215)sum++
   if(sum>h*.79)vertical++
  }
 }
 return vertical>0
}

function plausible(data,width,c){
 const {w,h,pixels,rows,cols}=c
 if(w<42||w>480||h<22||h>184||w<h*.76||w>h*9)return false
 // Deux compteurs de segments indépendants de la couleur du stylo.
 // Un trait droit isolé et un alignement de glyphes ne suffisent pas.
 const density=pixels/(w*h),thickness=pixels/(rows+cols)
 if(density<.027||density>.24||thickness>4||rows<h*1.52||cols<w*1.24||cols>w*4.15)return false
 // Sur un scan recompressé un paraphe très fin peut se scinder en boucles.
 if(w<55&&(w<1.8*h||density>.22||thickness>2.2||cols<w*1.5))return false
 if(w<75&&density>.21&&thickness>2.4)return false
 return !ruled(data,width,c)
}

function joinStrokes(c,parts){
 // Englober les traits détachés et les lettres à proximité immédiate
 // d'une boucle, sans descendre à la ligne suivante.
 const {x,y,w,h}=c
 let a=x,b=y,r=x+w,d=y+h
 for(let pass=0;pass<6;pass++){
  let changed=false
  for(const part of parts){
   if(part===c)continue
   const {x:i,y:j,w:u,h:v,pixels}=part
   if(i>=a&&j>=b&&i+u<=r&&j+v<=d)continue
   const gap=Math.max(i-r,a-i-u,0)
   if(gap>Math.min(21,Math.max(14,h*.31))||j>y+h+.14*h||j+v<y-.1*h)continue
   const tail=u>=Math.max(16,h*.33)&&u>v*3&&pixels/(u*v)<.68&&j>=y-h*.12
   const letter=v>=Math.max(12,h*.43)&&v<=h*1.2&&j>=y-h*.15&&j+v>=y+h*.6
   const linked=v>=h*.14&&u>=h*.13&&j>y+h*.47&&j+v<y+h*1.15&&gap<=h*.21
   if(!(tail||letter||linked)||pixels/(part.rows+part.cols)>3.9||
      Math.max(i+u,r)-Math.min(i,a)>Math.min(530,w*3.1))continue
   a=Math.min(a,i);b=Math.min(b,j);r=Math.max(r,i+u);d=Math.max(d,j+v)
   changed=true
  }
  if(!changed)break
 }
 return [a,b,r,d]
}

export function signatureZones(data,width,height){
 if(!data.length)return []
 const parts=components(data,width,height)
 const zones=[]
 for(const c of parts){
  if(!plausible(data,width,c))continue
  const area=joinStrokes(c,parts)
  const [x,y,u,v]=area
  const other=zones.find(([a,b,r,d])=>Math.min(r,u)>Math.max(a,x)&&Math.min(d,v)>Math.max(b,y))
  if(other){
   other[0]=Math.min(x,other[0]);other[1]=Math.min(y,other[1])
   other[2]=Math.max(u,other[2]);other[3]=Math.max(v,other[3])
  }else zones.push(area)
  if(zones.length>16)break
 }
 // Les marges protègent aussi les extrémités très claires au bord du trait.
 return zones.map(([x,y,u,v])=>[Math.max(0,x-24)/width,Math.max(0,y-9)/height,
  Math.min(width,u+18)/width,Math.min(height,v+12)/height])
}

export function signatureHints(source){
 const scale=edge/Math.max(source.width,source.height)
 const canvas=Math.abs(scale-1)<.001?source:document.createElement('canvas')
 try{
  if(canvas!==source){
   canvas.width=Math.max(1,Math.round(source.width*scale))
   canvas.height=Math.max(1,Math.round(source.height*scale))
   canvas.getContext('2d').drawImage(source,0,0,canvas.width,canvas.height)
  }
  const {width,height}=canvas
  const ctx=canvas.getContext('2d')
  if(ctx.isContextLost?.())throw Error(l10n('Image de la page indisponible.'))
  return signatureZones(ctx.getImageData(0,0,width,height).data,width,height)
 }finally{if(canvas!==source)canvas.width=canvas.height=0}
}
