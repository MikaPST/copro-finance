import {t as l10n} from './i18n.js'
// Les cadres de travail n'effacent rien tant que le Conseil n'a pas appliqué
// le masquage. Mesurer chaque geste dans le repère du canevas, même avec zoom.
export function maskEditor(sheet,zones,updated,changed=()=>{}){
 const layer=document.createElement('div')
 layer.className='mask-layer'
 sheet.append(layer)
 let selected=0,gesture
 const clamp=(n,min,max)=>Math.max(min,Math.min(max,n))
 function position(el,[x,y,u,v]){
  Object.assign(el.style,{left:x*100+'%',top:y*100+'%',width:(u-x)*100+'%',height:(v-y)*100+'%'})
 }
 function select(index,scroll=false){
  selected=(index+zones.length)%zones.length
  for(const [i,el] of [...layer.children].entries()){
   el.setAttribute('aria-pressed',String(i===selected))
   el.tabIndex=i===selected?0:-1
  }
  if(scroll)layer.children[selected].scrollIntoView({block:'nearest',inline:'nearest'})
  updated(selected)
 }
 function render(index){
  layer.replaceChildren()
  zones.forEach((zone,i)=>{
   const el=document.createElement('div')
   el.setAttribute('role','button')
   el.setAttribute('aria-label',(l10n("Zone")+" ")+(i+1)+(' '+l10n('sur')+' ')+zones.length+l10n(". Flèches pour déplacer, Maj et flèches pour redimensionner, Suppr pour retirer."))
   el.className='mask-frame'
   for(const side of ['nw','ne','sw','se']){
    const handle=document.createElement('span')
    handle.dataset.corner=side
    el.append(handle)
   }
   position(el,zone)
   layer.append(el)
  })
  select(index)
 }
 function modify(start,corner,dx,dy){
  let [x,y,u,v]=start
  if(!corner){
   dx=clamp(dx,-x,1-u)
   dy=clamp(dy,-y,1-v)
   x+=dx;u+=dx;y+=dy;v+=dy
  }else{
   const minX=Math.min(.005,u-x),minY=Math.min(.005,v-y)
   if(corner.endsWith('w'))x=clamp(x+dx,0,u-minX)
   else u=clamp(u+dx,x+minX,1)
   if(corner.startsWith('n'))y=clamp(y+dy,0,v-minY)
   else v=clamp(v+dy,y+minY,1)
  }
  zones[selected]=[x,y,u,v].map(n=>clamp(n,0,1))
  position(layer.children[selected],zones[selected])
 }
 function remove(){
  if(gesture)return
  zones.splice(selected,1)
  if(zones.length)render(Math.min(selected,zones.length-1))
  else updated(-1)
  changed()
 }
 layer.onpointerdown=e=>{
  if(gesture||e.button!==0||!e.isPrimary)return
  const el=e.target.closest('.mask-frame')
  if(!el)return
  e.preventDefault();e.stopPropagation()
  select([...layer.children].indexOf(el))
  el.focus({preventScroll:true})
  const rect=sheet.getBoundingClientRect()
  gesture={id:e.pointerId,x:(e.clientX-rect.left)/rect.width,y:(e.clientY-rect.top)/rect.height,
   zone:zones[selected],corner:e.target.dataset.corner}
  el.setPointerCapture(e.pointerId)
 }
 layer.onpointermove=e=>{
  if(e.pointerId!==gesture?.id)return
  const rect=sheet.getBoundingClientRect()
  modify(gesture.zone,gesture.corner,(e.clientX-rect.left)/rect.width-gesture.x,(e.clientY-rect.top)/rect.height-gesture.y)
 }
 layer.onpointerup=e=>{
  if(e.pointerId!==gesture?.id)return
  layer.onpointermove(e)
  gesture=null
  changed()
 }
 layer.onlostpointercapture=layer.onpointercancel=e=>{
  if(e.pointerId!==gesture?.id)return
  position(layer.children[selected],zones[selected]=gesture.zone)
  gesture=null
 }
 layer.onkeydown=e=>{
  e.stopPropagation()
  if(gesture)return
  if(e.key==='Delete'||e.key==='Backspace'){e.preventDefault();remove();layer.children[selected]?.focus();return}
  const move={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[e.key]
  if(!move)return
  e.preventDefault()
  const step=e.altKey?10:1
  modify(zones[selected],e.shiftKey?'se':'',step*move[0]/sheet.clientWidth,step*move[1]/sheet.clientHeight)
  changed()
 }
 render(0)
 return {remove,step:d=>{if(!gesture)select(selected+d,true)},add:zone=>{zones.push(zone);render(zones.length-1)},
  focus:()=>layer.children[selected]?.scrollIntoView({block:'nearest',inline:'nearest'}),
  dispose:()=>layer.remove()}
}
