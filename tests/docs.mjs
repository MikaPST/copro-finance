// Les chemins doivent être valides aussi dans les ZIP, sans serveur GitHub.
import {readFileSync,existsSync,readdirSync} from 'node:fs'
import {dirname,resolve,relative} from 'node:path'
import assert from 'node:assert/strict'
const documents=['README.md','NOTICE.md','SECURITY.md','CONTRIBUTING.md',...readdirSync('docs/wiki').filter(s=>s.endsWith('.md')).map(s=>'docs/wiki/'+s)]
const read=f=>readFileSync(f,'utf8')
let total=0
for(const file of documents){
 const text=read(file)
 const links=[...text.matchAll(/\]\(([^)]+)\)|(?:href|src)="([^"]+)"/g)]
 for(const [,md,html] of links){
  const link=md||html
  if(/^https?:\/\//.test(link))continue
  const [name,anchor]=link.split('#')
  const target=resolve(dirname(file),name||file.split('/').pop())
  assert(!relative('.',target).startsWith('..')&&existsSync(target),file+' → '+link)
  if(anchor){
   const headings=read(target).split('\n').filter(l=>/^#+ /.test(l)).map(l=>l.replace(/^#+ /,'').toLowerCase().replace(/[^\p{L}0-9 -]/gu,'').replaceAll(' ','-'))
   assert(headings.includes(decodeURIComponent(anchor)),file+' → '+link)
  }
  total++
 }
}
const readme=read('README.md')
const shots=['installation','vue-ensemble','depenses','mobile','documents','actions','budgets','comparatifs','revue','travaux','mcp']
for(const shot of shots){
 const path='docs/captures/portail/'+shot+'.png'
 assert(readme.includes(path))
 const data=readFileSync(path)
 assert.equal(data.readUInt32BE(0),0x89504e47)
 assert(data.readUInt32BE(16)>=400 && data.readUInt32BE(20)>=750)
}
assert(read('LICENSE').includes('GNU AFFERO GENERAL PUBLIC LICENSE'))
assert(read('wordpress-integration/copro-finance-connect/LICENSE.txt').includes('Version 2, June 1991'))
console.log(total+' liens internes, '+shots.length+' captures et deux licences vérifiés.')
