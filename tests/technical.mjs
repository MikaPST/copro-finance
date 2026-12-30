import assert from 'node:assert/strict'
import {readFileSync} from 'node:fs'
import {runInNewContext} from 'node:vm'

const load=path=>readFileSync(new URL('../'+path,import.meta.url),'utf8')
const catalogue=name=>JSON.parse(load('app/Locales/'+name+'.json'))
const common=Object.assign({},...['settings','shared','portal','installation'].map(catalogue))
const technical=catalogue('technical')
const codes=['en','it','es','de','pt']
const terms=['lire_synthese','read','diagnostiquer_exercice','expliquer_poste','lister_chantiers',
 'verifier_ajout','revisionAttendue','groupeTransfert','impactChargesCentimes','provisionsCentimes',
 'pairesTransfert','ajouter_depenses_travaux','impactTravauxCentimes','preuveSimulation',
 'importer_actions','parStatut','Provision','Régularisation']
for(const [key,row] of Object.entries(technical)){
 assert.equal(row.length,codes.length,key)
 if(Object.hasOwn(common,key))assert.deepEqual(row,common[key],key)
 for(const value of row){
  assert.ok(typeof value==='string'&&value.trim(),key)
  assert.deepEqual(value.match(/\{[a-z]+\}/g)?.sort(),key.match(/\{[a-z]+\}/g)?.sort(),key)
  if(key.startsWith('Sur budget '))assert.notEqual(value,key)
  for(const term of terms)if(key.includes(term))assert.ok(value.includes(term),term+' · '+value)
 }
}
const names=Object.fromEntries(['fr',...codes].map(key=>[key,key]))
const content={code:'fr',names,dict:{}}
for(const [i,code] of codes.entries())content.dict[code]=Object.fromEntries(
 Object.entries({...common,...technical}).map(([key,row])=>[key,row[i]]))
const context={document:{documentElement:{},getElementById:()=>({textContent:JSON.stringify(content)})}}
runInNewContext(load('public/assets/i18n-runtime.js'),context)
globalThis.CoproI18n=context.CoproI18n
const {use,t}=globalThis.CoproI18n
const {field,api,state,esc}=await import('../public/assets/ui.js')
const {deadline,workSteps}=await import('../public/assets/patrimoine-model.js')
const {metricEvidence}=await import('../public/assets/dashboard-model.js')
const year='2040-2041',prefix='demo',fromServer='server-report-'+year+'.pdf'
const evidence={totals:{evidence:{noRevision:{page:5}}},numbers:{}}
for(const code of Object.keys(names)){
 use(code)
 const {exportFileName}=await import('../public/assets/i18n.js?'+code)
 const filename=(format,editor=true,suggested='')=>exportFileName(format,year,editor,prefix,suggested)
 assert.equal(filename('annual'),t('bilan-interne')+'-'+year+'.pdf')
 assert.equal(filename('annual',false),t('bilan-publie')+'-'+year+'.pdf')
 assert.equal(filename('annualPublic'),filename('annual',false))
 assert.equal(filename('annual',true,fromServer),fromServer)
 for(const invalid of ['../'+fromServer,'x-2023-2024.pdf','x-'+year+'.zip']){
  assert.equal(filename('annual',true,invalid),filename('annual'))
 }
 for(const ext of ['Pdf','Xlsx','Csv']){
  const file=filename('tasks'+ext)
  assert.equal(file,t('bilan-actions')+'-'+year+'.'+ext.toLowerCase())
  assert.match(file,/^[a-z0-9-]+\.[a-z]+$/)
 }
 for(const format of ['summary','minutes','report']){
  const key=format==='minutes'&&code!=='fr'?'compte-rendu':format
  assert.equal(filename(format),prefix+'-'+year+'-'+t(key)+'.pdf')
  assert.match(filename(format),/^[a-z0-9-]+\.pdf$/)
 }
 for(const format of ['json','csv','xlsx','zip']){
  assert.equal(filename(format),prefix+'-'+year+'-'+format+'.'+format)
 }
 assert.deepEqual(workSteps,['À étudier','Voté','En cours','Terminé'])
 assert.deepEqual(deadline('2040-01-03','2040-01-01'),{key:'soon',label:t('Dans {jours} jours').replace('{jours}',2)})
 const proof=metricEvidence(evidence,'revised')
 assert.equal(proof.detail,t('Le budget voté reste la référence.'))
 assert.equal(proof.page,5)
 const custom='Enregistrer'
 const mapping=field('column','Nom',custom,[[custom,custom],['<Nom>','<Nom>']])
 assert.ok(mapping.includes('value="Enregistrer" selected>Enregistrer</option>'))
 assert.ok(mapping.includes('>'+esc('<Nom>')+'</option>'))
 if(code!=='fr'){
  assert.notEqual(t('TLS implicite'),'TLS implicite')
  assert.notEqual(proof.detail,'Le budget voté reste la référence.')
  assert.notEqual(t('Sur budget voté'),'Sur budget voté')
 }
 if(code==='en'){
  assert.equal(filename('annual'),'internal-report-2040-2041.pdf')
  assert.equal(filename('tasksPdf'),'action-report-2040-2041.pdf')
  assert.ok(t('Ouvrez un mois pour voir les pièces.').includes('documents'))
 }
}
// Seuls les bilans annuels peuvent reprendre le nom envoyé par le serveur.
const originalFetch=globalThis.fetch
state.id=year
state.data.nonce='demo'
try {
 for(const name of [fromServer,'../'+fromServer]){
  globalThis.fetch=async()=>new Response('PDF',{headers:{'Content-Disposition':'attachment; filename="'+name+'"','Content-Type':'application/pdf'}})
  for(const format of ['annual','annualPublic','tasksPdf','zip']){
   const blob=await api('export',{format})
   assert.equal(await blob.text(),'PDF')
   assert.equal(blob.name,name===fromServer&&format.startsWith('annual')?name:undefined)
  }
 }
} finally {
 globalThis.fetch=originalFetch
}
console.log('Traductions techniques, consignes MCP, valeurs libres, noms de téléchargement et réimport en six langues OK')
