import assert from 'node:assert/strict'
import {pageAlerts,checkCopyAlerts} from '../public/assets/collective-review.js'
import {compareRedactions,copyRules,prepareRedactions,recognized,redactionKey,redactionModels} from '../public/assets/redaction-memory.js'

const text='Conditions particulières\nSociété Exemple représentée par Monsieur FICTIF dûment habilité.'
const area=[.05,.1,.4,.15]
async function warning(body=text,zone=area,incomplete=[]){
 const pdf={pages:[body],maskHints:new Map([[1,[zone]]]),incomplete}
 const alerts=await prepareRedactions(pdf,pageAlerts(pdf))
 assert(!JSON.stringify([...alerts.values()]).includes('FICTIF'))
 return alerts.get(1)
}
const raster=(mark=255)=>({
 width:1,height:1,getContext:()=>({getImageData:()=>({data:Uint8ClampedArray.of(255,255,mark,255)})})
})
const sample=await warning()
const key=await redactionKey(sample,raster())
assert.match(key,/^[a-f0-9]{64}$/)
assert.equal(await redactionKey(await warning(),raster()),key)
assert.notEqual(await redactionKey(sample,raster(254)),key)
assert.notEqual(await redactionKey(await warning(text+' Signature'),raster()),key)
assert.notEqual(await redactionKey(await warning(text,[.05,.1,.5,.15]),raster()),key)
assert.notEqual(await redactionKey(await warning('Service technique'),raster()),key)
assert.equal(await redactionKey(sample,{width:1,height:1,getContext:()=>null}),undefined)
assert.equal((await warning(text,area,[1])).signal,undefined)
for(const body of ['Décompte individuel','Monsieur FICTIF\n01000 Ville','Preuve de dépôt\nContenu du pli\nExpéditeur\nDestinataire',
 'Ont voté pour\nEXEMPLE Camille (221)','Formulaire de vote par correspondance\nJe soussigné','M. ou Mme FICTIF',
 'Contact personnel de Mme FICTIF','Copropriétaire : Mme FICTIF','IBAN FR00 0000','Membres du CS : Mme FICTIF',
 'Mme FICTIF propriétaire du lot n°15','Adresse de facturation\nEXEMPLE\n4 rue du Test\n01000 Ville',
 'Adresse privée de Mme FICTIF','Mobile 06 00 00 00 00','Courriel personnel\nnom@example.invalid','']){
 assert.equal((await warning(body)).signal,undefined,body)
}

const record={scope:'redaction',type:sample.code,enabled:true,key,rev:7}
const recheck=next=>checkCopyAlerts({alerts:new Map([[1,next]])},{kept:[84]},new Map([[84,sample.code]]),
 [{page:1,code:sample.code,key,rev:7}],new Map([[84,sample]]))
assert.equal(recheck({...sample,zones:[[.051,.1,.399,.15]]}).size,0)
assert(recheck({...sample,zones:[area,[.1,.8,.4,.82]]}).has(84))
assert(recheck({...sample,zones:[[.1,.8,.4,.82]]}).has(84))
assert(recheck({...sample,signal:undefined}).has(84))
assert(recheck({...sample,fixed:true}).has(84))
// Une exception ponctuelle reste limitée aux zones effectivement relues.
const manual=(before,next)=>checkCopyAlerts({alerts:new Map([[1,next]])},{kept:[84]},
 new Map([[84,before.code]]),[],new Map([[84,before]]))
const additional={...sample,zones:[area,[.1,.8,.4,.82]]}
assert(manual(sample,additional).has(84))
assert(manual(sample,{...sample,zones:[[.1,.8,.4,.82]]}).has(84))
assert.equal(manual(sample,{...sample,zones:[[.051,.1,.399,.15]]}).size,0)
assert.equal(manual(additional,additional).size,0)
const models=redactionModels([record,{...record,scope:'type'}])
const signal=new AbortController().signal
const compare=(w,render)=>compareRedactions({alerts:new Map([[123,w]]),models,pdf:{render},signal,progress:()=>{}})
const same=await warning()
await compare(same,async n=>{assert.equal(n,123);return raster()})
assert.equal(recognized(same,models),record)
assert.equal(recognized(same,redactionModels([{...record,enabled:false}])),null)
assert.equal(recognized(same,redactionModels([{...record,type:'identity'}])),null)
assert.equal(recognized(same,redactionModels([])),null)
const failed=await warning()
await compare(failed,async()=>{throw Error('Rendu indisponible')})
assert.equal(recognized(failed,models),null)
const choice={code:record.type,key,rev:0}
const decisions=new Map([[2,choice],[3,choice],[5,choice],[8,choice],[9,choice]])
const exceptions=new Map([[2,record.type],[3,record.type],[5,'votes'],[8,record.type]])
const rules=copyRules([1,3,5,8,9],decisions,exceptions,new Map([[8,[area]]]))
assert.deepEqual(rules,[{...choice,page:2}])
decisions.clear()
choice.rev=10
assert.equal(rules[0].rev,0)
console.log('Mémoire des faux positifs · contenu, pixels, motifs, indisponibilité, retrait et pagination vérifiés.')
