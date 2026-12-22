import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'

const code=readFileSync(new URL('../public/assets/preferences.js',import.meta.url))
const {preferenceKey}=await import('data:text/javascript;base64,'+code.toString('base64'))
const values=new Map([['origine-mode','dark'],['origine-other','light']])
const storage={
 getItem:key=>values.get(key)??null,
 setItem:(key,value)=>values.set(key,value),
 removeItem:key=>values.delete(key)
}
assert.equal(preferenceKey(storage,'mode'),'copro-finance-mode')
assert.equal(values.get('copro-finance-mode'),'dark')
assert(!values.has('origine-mode'))
assert.equal(values.get('origine-other'),'light')
values.set('origine-mode','light')
preferenceKey(storage,'mode')
assert.equal(values.get('copro-finance-mode'),'dark')
assert.equal(preferenceKey({...storage,setItem(){throw Error('quota')}},'other'),'copro-finance-other')
assert.equal(values.get('origine-other'),'light')
console.log('Préférences · migration, priorité des nouveaux réglages et stockage indisponible vérifiés')
