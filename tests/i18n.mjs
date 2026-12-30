import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'
import {runInNewContext} from 'node:vm'

const load=path=>readFileSync(new URL('../'+path,import.meta.url),'utf8')
const dict=JSON.parse(load('app/Locales/portal.json'))
const labels=JSON.parse(load('app/Locales/shared.json'))
const settings=JSON.parse(load('app/Locales/settings.json'))
for(const attr of ['hidden disabled','disabled checked','noopener noreferrer nofollow ugc']){
 assert.ok(!(attr in dict) && !(attr in labels),'Les attributs HTML restent indépendants de la langue')
}
const codes=['en','it','es','de','pt']
const names=Object.fromEntries(['fr',...codes].map(key=>[key,key]))
const content={code:'fr',names,dict:{}}
for(const [i,code] of codes.entries())content.dict[code]=Object.fromEntries(
 Object.entries({...dict,...labels,...settings}).map(([key,row])=>[key,row[i]]))
const document={documentElement:{},getElementById:()=>({textContent:JSON.stringify(content)})}
const context={document}
runInNewContext(load('public/assets/i18n-runtime.js'),context)
globalThis.CoproI18n=context.CoproI18n
const {t,use,code}=globalThis.CoproI18n
const {choices,field,esc}=await import('../public/assets/ui.js')
const saved=choices(['À faire','En cours','Terminé'],'En cours')
for(const locale of codes){
 use(locale)
 assert.equal(document.documentElement.lang,locale)
 assert.equal(t('Vue d’ensemble'),dict['Vue d’ensemble'][codes.indexOf(locale)])
 assert.equal(t('__proto__'),'__proto__')
 assert.equal(t('constructor'),'constructor')
 assert.equal(choices(['À faire','En cours','Terminé'],'En cours'),saved,'valeurs libres')
 const html=field('status','Statut','En cours',['À faire','En cours','Terminé'])
 assert.ok(html.includes('value="En cours" selected>'+esc(t('En cours'))+'</option>'))
 assert.ok(html.includes('name="status"'))
 assert.ok(field('title','Statut','Enregistrer').includes('value="Enregistrer"'))
 use('xx')
 assert.equal(code(),locale)
}
use('fr')
assert.equal(t('En cours'),'En cours')
console.log('Libellés, listes, contenu saisi et retour au français OK')
