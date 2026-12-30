import {t as l10n} from './i18n.js'
// Les photos suivent le même parcours que les scans PDF, y compris les
// contrôles de confidentialité, de période et les doublons avant validation.
export const documentFormats='.pdf,application/pdf,.jpg,.jpeg,.png,image/jpeg,image/png'
export const isPhoto=file=>/\.(?:jpe?g|png)$/i.test(file.name)
export const isDocument=file=>/\.pdf$/i.test(file.name)||isPhoto(file)

// Lire les dimensions avant de réserver une surface de décompression.
function pixels(bytes,png){
 const u16=i=>bytes[i]*256+bytes[i+1]
 const u32=i=>u16(i)*65536+u16(i+2)
 if(png){
  if(u32(0)===0x89504e47&&u32(4)===0x0d0a1a0a&&u32(8)===13&&u32(12)===0x49484452)
   return [u32(16),u32(20)]
 }else if(u16(0)===0xffd8){
  for(let i=2;i+8<bytes.length;){
   if(bytes[i++]!==255)break
   while(bytes[i]===255)i++
   const type=bytes[i++],size=u16(i)
   if(size<2||i+size>bytes.length||type===0xda)break
   if([0xc0,0xc1,0xc2].includes(type)&&size>=8)return [u16(i+5),u16(i+3)]
   i+=size
  }
 }
 return []
}
export async function photoPdf(input,signal){
 signal.throwIfAborted()
 if(!input.size||input.size>20*1024*1024)throw Error(l10n('Photo vide ou supérieure à 20 Mio.'))
 const png=/\.png$/i.test(input.name)
 const [w,h]=pixels(new Uint8Array(await input.arrayBuffer()),png)
 if(!w||!h)throw Error(l10n('Image illisible. Choisissez une photo JPG ou PNG.'))
 if(w*h>24000000||Math.max(w,h)>16000)throw Error(l10n('Photo trop grande. Réduisez-la à 24 mégapixels maximum.'))
 signal.throwIfAborted()
 const bitmap=await createImageBitmap(input,{imageOrientation:'from-image'}).catch(()=>null)
 if(!bitmap)throw Error(l10n('Photo illisible. Vérifiez le fichier JPG ou PNG.'))
 const canvas=document.createElement('canvas')
 try{
  signal.throwIfAborted()
  const scale=Math.min(1,2800/Math.max(bitmap.width,bitmap.height))
  canvas.width=Math.max(1,Math.round(bitmap.width*scale))
  canvas.height=Math.max(1,Math.round(bitmap.height*scale))
  const ctx=canvas.getContext('2d',{alpha:false})
  if(!ctx)throw Error(l10n('La photo ne peut pas être traitée sur cet appareil.'))
  ctx.fillStyle='#fff'
  ctx.fillRect(0,0,canvas.width,canvas.height)
  ctx.drawImage(bitmap,0,0,canvas.width,canvas.height)
  const jpeg=await new Promise(resolve=>canvas.toBlob(resolve,'image/jpeg',.92))
  if(!jpeg?.size||jpeg.type!=='image/jpeg'||ctx.isContextLost?.())throw Error(l10n('Impossible de préparer cette photo.'))
  const {imagePdf}=await import('./collective-pdf.js')
  signal.throwIfAborted()
  // Seuls les pixels de la page entrent dans le fichier, sans les données EXIF.
  const pdf=imagePdf(1),unit=842/Math.max(canvas.width,canvas.height)
  pdf.page({width:canvas.width*unit,height:canvas.height*unit},canvas,jpeg)
  return new File([pdf.file()],input.name.replace(/\.[^.]+$/,'.pdf'),{type:'application/pdf',lastModified:0})
 }finally{
  bitmap.close()
  canvas.width=canvas.height=0
 }
}
