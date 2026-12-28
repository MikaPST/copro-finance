import assert from 'node:assert/strict'
import {webcrypto} from 'node:crypto'
import {digestHex,documentCipher} from '../public/assets/document-crypto.js'

// Une relecture commencée sur HTTPS doit être lisible dans les deux sens.
const bytes=text=>new TextEncoder().encode(text)
const file=bytes('%PDF-1.7 · contenu de recette'),info=bytes('exercice et page')
const summary=webcrypto.getRandomValues(new Uint8Array(32))
const derivation={salt:bytes('Copro Finance · relecture PDF'),info}
async function backend(crypto){
 Object.defineProperty(globalThis,'crypto',{value:crypto,configurable:true})
 return {hash:await digestHex(file),draft:await documentCipher(file.buffer,derivation),summary:await documentCipher(summary)}
}
const original=Object.getOwnPropertyDescriptor(globalThis,'crypto')
try{
 const secure=await backend(webcrypto),lan=await backend({})
 assert.equal(lan.hash,secure.hash)
 for(const name of ['summary','draft']){
  for(const [sender,reader] of [[secure,lan],[lan,secure]]){
   const iv=webcrypto.getRandomValues(new Uint8Array(12))
   const clear=bytes('Page 4 · deux zones masquées')
   const sealed=new Uint8Array(await sender[name].encrypt(iv,clear,info))
   assert.deepEqual(new Uint8Array(await reader[name].decrypt(iv,sealed,info)),clear)
   await assert.rejects(async()=>reader[name].decrypt(iv,sealed,bytes('autre exercice')))
  }
 }
}finally{
 if(original)Object.defineProperty(globalThis,'crypto',original)
 else delete globalThis.crypto
}
console.log('Relectures et empreintes compatibles avec et sans Web Crypto')
