// Sur une IP du LAN en HTTP, le navigateur ne fournit pas SubtleCrypto.
// Les calculs restent sur le poste, y compris pour un PDF encore non masqué.
const hashes=()=>import('./noble/hashes-2.5.1/sha2.js')

export async function digestHex(bytes){
 const digest=crypto.subtle
  ?new Uint8Array(await crypto.subtle.digest('SHA-256',bytes))
  :(await hashes()).sha256(new Uint8Array(bytes))
 return Array.from(digest,b=>b.toString(16).padStart(2,'0')).join('')
}

// Une clé par document ou par index. Le contexte est authentifié à chaque appel.
export async function documentCipher(bytes,derivation){
 const {subtle}=crypto
 if(subtle){
  const aes={name:'AES-GCM',length:256}
  const key=derivation
   ?await subtle.deriveKey({name:'HKDF',hash:'SHA-256',salt:derivation.salt,info:derivation.info},
      await subtle.importKey('raw',bytes,'HKDF',false,['deriveKey']),aes,false,['encrypt','decrypt'])
   :await subtle.importKey('raw',bytes,aes,false,['encrypt','decrypt'])
  const options=(iv,additionalData)=>({name:'AES-GCM',iv,additionalData})
  return {
   encrypt:(iv,plain,aad)=>subtle.encrypt(options(iv,aad),key,plain),
   decrypt:(iv,sealed,aad)=>subtle.decrypt(options(iv,aad),key,sealed)
  }
 }
 const {gcm}=await import('./noble/ciphers-2.5.0/aes.js')
 let key=bytes
 if(derivation){
  const [{hkdf},{sha256}]=await Promise.all([import('./noble/hashes-2.5.1/hkdf.js'),hashes()])
  key=hkdf(sha256,new Uint8Array(bytes),derivation.salt,derivation.info,32)
 }
 return {
  encrypt:(iv,plain,aad)=>gcm(key,iv,aad).encrypt(plain),
  decrypt:(iv,sealed,aad)=>gcm(key,iv,aad).decrypt(sealed)
 }
}
