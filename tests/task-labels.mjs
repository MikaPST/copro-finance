import assert from 'node:assert/strict'
import {taskLabels,taskProgress,taskBadges,taskFields,paintTaskLabels,openTaskLabels} from '../public/assets/task-labels.js'
import {state as S} from '../public/assets/ui.js'

assert.deepEqual(taskLabels({}),[])
assert.deepEqual(taskProgress({}),{done:0,total:0})
assert.equal(taskBadges({}),'')
const d={labels:'  Énergie,  ÉNERGIE\n  Bâtiment   A ; Eau ',checklist:'[X] Devis\r\n[ ] Appel\n- [x] Accord'}
assert.deepEqual(taskLabels(d),['Énergie','Bâtiment A','Eau'])
assert.deepEqual(taskProgress(d),{done:2,total:3})
assert.match(taskBadges(d),/2 \/ 3 étapes/)
assert.equal(taskFields({},[{data:d}]).match(/data-pick-label=/g).length,3)
const malformed={description:'</textarea><img src=x>',labels:'<style>test</style>',checklist:'[ ] "><svg onload=alert(1)>'}
for(const html of [taskBadges(malformed),taskFields(malformed,[])]){
 assert.doesNotMatch(html,/<img|<style>|<svg onload=/i)
}

// Le catalogue contient aussi les étiquettes préparées avant la première action.
const tags=[
 {name:'Énergie',color:'#2563EB',count:3,trashed:1},
 {name:'Entretien',color:'#ffffff',count:0},
 {name:'Sans couleur',color:'',count:0},
 {name:'"<img>',color:'red; background:url(https://example.invalid)',count:0}
]
S.data={user:{edit:true},view:{actionLabels:tags,exercise:{state:'Archivé'}}}
const suggestions=taskFields({},[{data:{labels:'énerGIE, Autre'}}])
assert.equal(suggestions.match(/data-pick-label=/g).length,5)
assert.match(suggestions,/data-pick-label="Entretien"/)
assert.doesNotMatch(suggestions,/<img|url\(|style=/i)
assert.equal(taskFields({labels:'ENTRETIEN'},[]).match(/data-pick-label=/g).length,3)
assert.match(taskBadges({labels:'Énergie'}),/data-chip-label="Énergie"/)
assert.doesNotMatch(taskBadges({labels:'Énergie'}),/data-task-label=/)
// Un exercice archivé, un accès en lecture et un module coupé n'ouvrent aucun dialogue.
openTaskLabels()
S.data.view.exercise.state='Brouillon'
S.data.user.edit=false
openTaskLabels()
S.data.user.edit=true
S.data.modules={enabled:{action:false}}
openTaskLabels()

function badge(name){
 const rules=new Map()
 return {
  dataset:{chipLabel:name},rules,
  style:{setProperty:(name,value)=>rules.set(name,value),removeProperty:name=>rules.delete(name)}
 }
}
const blue=badge('éNERGIE'),white=badge('Entretien'),automatic=badge('Sans couleur'),bad=badge('"<img>')
const report=badge()
report.textContent='Énergie'
const root={querySelectorAll:()=>[blue,white,automatic,bad,report]}
paintTaskLabels(root)
assert.equal(blue.rules.get('--chip-bg'),'#2563eb')
assert.equal(blue.rules.get('--chip-color'),'#ffffff')
assert.deepEqual(report.rules,blue.rules)
assert.equal(white.rules.get('--chip-color'),'#000000')
assert.equal(automatic.rules.size,0)
assert.equal(bad.rules.size,0)
// Le contraste de chaque nuance de gris reste lisible sur les deux thèmes.
for(let level=0;level<256;level++){
 tags[0].color='#'+level.toString(16).padStart(2,'0').repeat(3)
 paintTaskLabels(root)
 const c=level/255,light=c<=.04045?c/12.92:((c+.055)/1.055)**2.4
 assert.ok((blue.rules.get('--chip-color')==='#000000'?(light+.05)/.05:1.05/(light+.05))>=4.5)
}
S.data={}
paintTaskLabels(root)
assert.equal(blue.rules.size,0)
assert.equal(blue.dataset.chipColor,undefined)
console.log('Actions · étiquettes, couleurs, contraste, étapes, suggestions et échappement des textes validés')
