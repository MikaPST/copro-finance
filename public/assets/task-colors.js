// Rendu commun des étiquettes, sans accès à la session ni au catalogue du Conseil.
export function tone(label){
 let number=0
 for(const char of label.toLocaleLowerCase('fr'))number=(number*31+char.codePointAt(0))%6
 return number
}
export const hex=value=>typeof value==='string'&&/^#[a-f\d]{6}$/i.test(value)?value.toLowerCase():''

// Choisir l’encre offrant le meilleur contraste sur la couleur exacte du fond.
export function ink(color){
 const linear=i=>{
  const c=parseInt(color.slice(i,i+2),16)/255
  return c<=0.04045?c/12.92:((c+0.055)/1.055)**2.4
 }
 const luminance=0.2126*linear(1)+0.7152*linear(3)+0.0722*linear(5)
 return (luminance+0.05)/0.05>=1.05/(luminance+0.05)?'#000000':'#ffffff'
}
export function paintChip(el,name,color){
 el.dataset.labelTone=String(tone(name))
 if(color){
  el.style.setProperty('--chip-bg',color)
  el.style.setProperty('--chip-color',ink(color))
  el.dataset.chipColor=color
 }else{
  el.style.removeProperty('--chip-bg')
  el.style.removeProperty('--chip-color')
  delete el.dataset.chipColor
 }
}
