import assert from 'node:assert/strict'
import {readLedger} from '../public/assets/syndic-tables.js'
import {reconcile} from '../public/assets/syndic-annex.js'
import {analyzePdf,collectionKind,reviewType} from '../public/assets/syndic-review.js'
import {detect} from '../public/assets/document-analysis.js'
import {changedProof} from '../public/assets/document-recap.js'
import {sensitivePages,pageAlerts,checkCopyAlerts} from '../public/assets/collective-review.js'
import {textMaskHints,scanMaskHints} from '../public/assets/pdf-mask-hints.js'
import {unlinkedDocuments,nextDocument} from '../public/assets/import-guide.js'

const docs=['linked','current','restricted','legacy','free'].map(id=>({id,data:{file:id+'-1',filename:id+'.pdf'}}))
assert.deepEqual(unlinkedDocuments({
 records:{document:docs,expense:[{data:{references:[{document:'linked',page:1},{document:'current',file:'current-0',page:2}]}}]},
 library:{restricted:{'restricted-1':true}},initial:{items:[{references:[{file:'legacy.pdf',page:2}]}]},totals:{}
}).map(d=>d.id),['current','free'])

// Aucune pièce réelle. Contrôler la colonne par sa position, même si d’autres montants sont présents.
const ex={id:'2040-2041',start:'2040-10-01',end:'2041-09-30'}
{
 const doc={id:'x',data:{file:'one',title:'6522 Etat des depenses 2040-2041 V3',category:'Autre document'}}
 const v={exercise:{...ex,state:'Brouillon'},records:{document:[doc]},totals:{budgets:[null,null],referenceAmount:null}}
 assert.equal(nextDocument(v)?.doc.id,'x')
 assert.equal(nextDocument({...v,library:{restricted:{one:true}}}),null)
 assert.equal(nextDocument({...v,exercise:ex}),null)
 assert.equal(nextDocument({...v,records:{...v.records,expense:[{data:{references:[{document:'x',file:'one'}]}}]}}),null)
 assert.equal(nextDocument({...v,records:{document:[doc,{id:'y',data:{...doc.data,file:'two'}}]}}),null)
 assert.equal(nextDocument({...v,totals:{budgets:[null,0],referenceAmount:null}}),null)
 doc.data.title='Comparatif budgétaire travaux 2040-2041'
 assert.equal(nextDocument(v),null)
 doc.data.title='Budget initial 2041-2042'
 assert.equal(nextDocument(v),null)
 doc.data.title='Comparatif budgétaire 2040–41'
 assert.equal(nextDocument(v)?.doc.id,'x')
}
assert.equal(analyzePdf({bundle:'invitation',pages:['Convocation à l’assemblée générale']},'M. ou Mme EXEMPLE.pdf',ex,[],[]).confidential,true)
const call='Appel travaux\nTantièmes et quote-part\nMontant de votre appel\nTotal à payer\nPour la convocation de l’assemblée générale, contactez le syndic.'
assert.equal(collectionKind(call),null)
for(const pdf of [{pages:[call]},{bundle:'invitation',pages:[call]},{bundle:'minutes',selection:[2],cover:call,pages:['','FACTURE N° 92\nTotal TTC 420,00 €']}]){
 const result=analyzePdf(pdf,'piece-renommee.pdf',ex,[],[])
 assert(result.confidential&&result.call)
 assert.deepEqual(result.drafts,{document:[]})
}
assert.equal(collectionKind('Facture\nRappel de la convocation de l’assemblée générale'),null)
assert.equal(collectionKind('CONVOCATION À L’ASSEMBLÉE GÉNÉRALE'), 'invitation')
assert.equal(collectionKind('Page source 1 sur 100\nConvocation du 19 février 2041 et annexes comptables'), 'invitation')
const minutes='Procès-verbal de l’assemblée générale\nLes appels de fonds seront trimestriels.'
assert.deepEqual(sensitivePages({pages:[
 'Assemblée générale. 1 200 tantièmes. Résolution adoptée.',
 'Ont voté pour · EXEMPLE Camille (20)',
 'EXEMPLE Camille (20), FICTIF Camille (10), EXEMPLE Dominique (30)',
 'Règlement de la totalité (2025) · 1 200,00 €',
 'Monsieur EXEMPLE\n18 rue du Test\n01000 Ville'
]}),[2,3,5])
{
 // Un quart de tour et une origine décalée. Les prix en colonne séparée
 // doivent rester lisibles et les propositions contenir uniquement des nombres.
 const rotated={getViewport:()=>({width:800,height:500,convertToViewportPoint:(x,y)=>[y-10,x-5]})}
 const native=(...values)=>textMaskHints(rotated,{items:values.map((str,i)=>({
  str,transform:[10,0,0,10,55+i*200,110],width:140
 }))})
 const hints=native('Membres du CS : Mme Exemple','1 200 EUR')
 assert.equal(hints.length,1)
 const [x,y,u,v]=hints[0]
 assert(x<.125&&u>.125&&y<.10&&v>.38&&v<.5)
 assert.deepEqual(native('Travaux votés en tantièmes (2025)'),[])
 assert.deepEqual(native('Entretien de la résidence','1 200,00 €'),[])
 const word=(n,left,str)=>['5',1,1,1,1,n,left,400,65,21,95,str].join('\t')
 const tsv=[word(1,10,'Mme'),word(2,80,'Exemple'),word(3,650,'1'),word(4,720,'200,00'),word(5,800,'€')].join('\n')
 const scan=scanMaskHints(tsv,1000,1000)
 assert.equal(scan.length,1)
 assert(scan[0][0]<.01&&scan[0][1]<.4&&scan[0][2]>.145&&scan[0][2]<.2&&scan[0][3]>.421)
 assert.deepEqual(scanMaskHints(tsv,0,1000),[])
 // Un code postal d'entreprise et le nom du représentant sont imprimés
 // dans deux colonnes. L'OCR peut les ranger sur une seule ligne.
 const row=(left,start=660)=>scanMaskHints([...left.map((s,i)=>word(i+1,20+i*70,s)),
  word(5,start,'Monsieur'),word(6,start+70,'Exemple')].join('\n'),1000,1000)
 const cedex=['01000','VILLE','CEDEX','1']
 assert.deepEqual(row(cedex),row([]))
 assert(row(cedex,310)[0][0]<.02)
 assert(row(['Mme','Exemple'])[0][0]<.02)
 assert(row(['01000','VILLE'])[0][0]<.02)
 assert(row(['01000','Mme','Exemple','CEDEX'])[0][0]<.02)
 const alerts=pageAlerts({pages:['Mme Exemple','Décompte individuel'],maskHints:new Map([[1,scan],[2,hints]])})
 assert.deepEqual(alerts.get(1).zones,scan)
 assert(alerts.get(2).fixed&&!alerts.get(2).zones)
 assert(!JSON.stringify([...alerts.values()]).includes('Exemple'))
}
{
 // Mots OCR entièrement fictifs, avec colonnes et scores de confiance.
 const scan=(...rows)=>scanMaskHints(rows.flatMap((r,i)=>r.map(([text,c,x,y,w,h],j)=>
  [5,1,1,1,i+1,j+1,x,y,w,h,c,text].join('\t'))).join('\n'),1000,1500)
 // Même ligne de lecture, deux colonnes. Garder la référence et le montant.
 const billing=scan([['Mme EXEMPLE',95,50,100,155,25],['Facture 458',90,650,100,170,25]],
  [['3 rue du Test',95,50,150,155,25],['Total TTC',90,650,150,115,25],['120,00',95,800,150,85,25],['EUR',95,895,150,55,25]],
  [['01000 Ville',95,50,200,155,25]])
 assert.equal(billing.length,3)
 assert(billing.every(([l,,r])=>l<.05&&r>.205&&r<.3))
 const header=[['Année',30,50,100,60,8],['mme',3,300,90,50,24],['une',20,354,100,26,6],
  ['HT',32,540,100,54,6],['==',0,775,100,45,6]]
 const stamp=[['BP',90,480,500,18,16],['99123',60,510,500,34,16],
  ['mr',35,555,499,20,18],['des',32,580,499,44,18]]
 const phone=[['Tél.',82,510,520,32,12],['01',72,550,520,14,12]]
 const rcs=[['RCS',32,510,538,28,12],['VILLE',48,544,538,42,12]]
 assert.deepEqual(scan(header),[])
 assert.deepEqual(scan(stamp,phone,rcs),[])
 assert.deepEqual(scan(header,stamp,phone,rcs),[])
 assert.deepEqual(scan([['TSA',80,475,500,24,16],...stamp.slice(1)],phone,[['SIRET',70,505,530,50,14]]),[])
 // Sans indices concordants, préserver le cadre, même sur un mot mal lu.
 for(const [row,index,near] of [[header,1,[]],[stamp,2,[phone,rcs]]]){
  for(const [offset,column,value] of [[0,0,'Mme'],[0,1,90],[1,1,91],[1,1,''],[0,1,-1],[1,0,'FICTIF'],[1,0,'exemple']]){
   const copy=structuredClone(row)
   copy[index+offset][column]=value
   assert.equal(scan(copy,...near).length,1)
  }
  const extra=structuredClone(row)
  extra.splice(index+2,0,['Nom',30,row[index+1][2]+48,row[index+1][3],25,12])
  assert.equal(scan(extra,...near).length,1)
 }
 assert.equal(scan(header.slice(1)).length,1)
 assert.equal(scan(header.slice(0,3)).length,1)
 assert.equal(scan(stamp,phone).length,1)
 assert.equal(scan(stamp,rcs).length,1)
 assert.equal(scan(stamp,phone,[['RCS',90,120,532,32,14]]).length,1)
 assert.equal(scan(stamp,phone,[['RCS',90,510,980,32,14]]).length,1)
 const otherColumn=stamp.map(([text,c,x,y,w,h],j)=>[text,c,j>=2?x+220:x,y,w,h])
 assert.equal(scan(otherColumn,phone,rcs).length,1)
 assert.equal(scan([stamp[0],['99123',60,510,500,34,16],['mr',25,563,498,20,16],['des',30,660,499,52,16]],phone,rcs).length,1)
 const resident=[['Mme',83,720,102,25,11],['Exemple',92,750,102,56,11]]
 assert.equal(scan([...header,...resident]).length,1)
 assert.equal(scan([...stamp,...resident],phone,rcs).length,1)
 assert.deepEqual(scan(header,stamp,phone,rcs,resident),scan(resident))
 assert.equal(scan([...header,['Contact privé : test@example.invalid',96,850,102,100,11]]).length,1)
 assert.equal(scan([...header,['Ont voté · EXEMPLE Camille (221)',89,850,102,120,11]]).length,1)
}
{
 const alerts=pageAlerts({pages:['Ont voté pour · FICTIF Camille (221)','Décompte individuel','Monsieur EXEMPLE\n01000 Ville']})
 assert(!alerts.get(1).fixed&&alerts.get(2).fixed&&!alerts.get(3).fixed&&alerts.get(3).requiresMask)
 const copy={kept:[3,7,9]}
 const consent=new Map([[3,'votes'],[7,'personal'],[9,'recipient']])
 assert.deepEqual([...checkCopyAlerts({alerts},copy,consent).keys()],[7,9])
 assert.deepEqual([...checkCopyAlerts({alerts},copy,new Map([[1,'votes'],[3,'form']])).keys()],[3,7,9])
 const fresh={alerts:new Map([[1,alerts.get(1)]]),risks:[1]}
 assert.equal(checkCopyAlerts(fresh,copy,consent).size,0)
 assert.deepEqual(fresh.risks,[])
 assert.equal(fresh.reviewedAlerts.get(1),'votes')
}
{
 // Mêmes contrôles sur texte, positions OCR et alerte de la page entière.
 const review=text=>{
  const words=text.split('\n').map((line,i)=>[5,1,1,1,i+1,1,20,20+i*32,400,20,95,line].join('\t'))
  const zones=scanMaskHints(words.join('\n'),600,900)
  return pageAlerts({pages:[text],maskHints:new Map([[1,zones]])}).get(1)
 }
 const bill='Mme EXEMPLE\n12 rue de la Démonstration\n01000 Ville fictive\nTotal TTC 120,00 EUR'
 const recipient=review(bill)
 assert(recipient.requiresMask&&!recipient.fixed&&recipient.code==='recipient')
 assert.equal(recipient.zones.length,3)
 assert(!JSON.stringify(recipient).includes('EXEMPLE'))
 assert.equal(review('Références 12-34567 pour la façade et 34-12345 pour les stores\nMme TEST propriétaire du lot n°15').code,'identity')
 assert.equal(review('Références 12-34567 pour la façade et 34-12345 pour les stores\nMme TEST').advisory,true)
 assert.equal(review('Mme EXEMPLE\n12 rue de la Démonstration\nTotal TTC 120 EUR').zones.length,2)
 assert.equal(review('Destinataire : EXEMPLE\n10 avenue du Parc\n69001 Ville').zones.length,3)
 assert.equal(review('Adresse de facturation\nEXEMPLE Camille\n7 place du Test\n75000 Ville\nTotal TTC 120 EUR').zones.length,4)
 const combined=pageAlerts({pages:[bill],signatures:new Map([[1,[[.2,.8,.4,.9]]]])}).get(1)
 assert(combined.requiresMask&&combined.other==='recipient'&&!combined.fixed)
 const terms='Confidentialité durant cinq (5) ans.\nFait en deux (2) exemplaires.\nLe client dispose de vingt-cinq (25) jours.'
 for(const text of [
  terms,'Préavis d’un (1) mois.\nDurée de trois (3) mois.', 'Vote en tantièmes\n'+terms,
  'Article sur les tantièmes · Dépenses communes (2025)',
  'Vous pouvez exercer vos droits sur les données à caractère personnel\npar courriel à confidentialite@example.invalid',
  'Sous dix (10)\njours, ou dans les trente (30) jours suivants.'
 ])assert.equal(review(text),undefined)
 const mix=review('Ont voté contre la résolution\nÉXEMPLE Marie-Anne (321)\n'+terms)
 assert.equal(mix.code,'votes')
 assert.equal(mix.zones.length,1)
 assert.equal(review('Ont voté pour\nÉXEMPLE Camille (2025)').code,'votes')
 assert.equal(review('Abstentions\nÉXEMPLE Camille\n(331)').zones.length,2)
 assert.equal(review('Ont voté pour\nÉXEMPLE\nCamille (331)').zones.length,2)
 assert.equal(review('Contact personnel : nom@example.invalid').zones.length,1)
 assert.equal(review('Adresse privée : nom@example.invalid').zones.length,1)
 assert.equal(review('Copropriétaire : Mme ExEMPLE\nportable 06 00 00 00 00').zones.length,2)
 const contract='Conditions particulières\nSociété Exemple, 10 rue du Test 01000 Ville\nreprésentée par\nMonsieur FICTIF dument habilité à cet effet.'
 const rep=review(contract)
 assert.equal(rep.code,'representative')
 assert(!rep.fixed&&rep.zones.length===1)
 assert.equal(review(contract.replace('par\n','par ')).code,rep.code)
 assert.equal(review('Contrat de fourniture\nPour le fournisseur\n01000 Ville CEDEX 3\nPour le Client,\nRéférence Client 123\nMonsieur TEST').code,rep.code)
 // Un mandat n'efface jamais un autre destinataire ou une pièce privée.
 for(const recipient of ['Mme Exemple\n10 rue du Test\n01000 Ville','M. ou Mme Exemple\n01000 Ville','Destinataire : M. TEST\n01000 Ville']){
  for(const text of [recipient+'\n'+contract,contract+'\n'+recipient]){
   const alert=review(text)
   assert(!alert.fixed&&alert.code==='recipient'&&alert.requiresMask&&alert.zones?.length)
   assert.equal(checkCopyAlerts({alerts:new Map([[1,alert]])},{kept:[84]},new Map([[84,rep.code]])).size,1)
  }
 }
 for(const privateText of ['Votre quote-part','Décompte individuel','Preuve de dépôt\nContenu du pli\nExpéditeur\nDestinataire']){
  assert(review(contract+'\n'+privateText).fixed)
 }
 // Une adresse du syndic et des civilités dans la liste des lots ne
 // constituent pas un courrier adressé à chacun des participants.
 const title='PROCÈS -VERBAL DE L’ASSEMBLÉE GÉNÉRALE DES COPROPRIÉTAIRES'
 const attendees='Copropriétaires présents et représentés :\nEXEMPLE Alpha (125) FICTIF Beta (80)'
 const absentees='Copropriétaires absents ou non représentés\nM. ou Mme EXEMPLE Gamma (95) M. ou Mme FICTIF Delta (45)'
 const attendance=['Syndic, 2 rue du Test 01000 Ville',title,'01234 Ville fictive',attendees,
  'Total des présents en tantièmes',absentees,'Question 1 - Budget annuel'].join('\n')
 for(const text of [attendance,'\n'+attendance.replaceAll('\n','\r\n'),attendance.replace('ASSEMBLÉE','AS SEMBLÉE')]){
  const alert=review(text)
  assert.equal(alert.code,'attendance')
  assert(alert.requiresMask&&!alert.fixed&&alert.zones.length===2)
  assert.equal(checkCopyAlerts({alerts:new Map([[1,alert]])},{kept:[1]},new Map([[1,alert.code]])).size,1)
 }
 const ink=pageAlerts({pages:[attendance],signatures:new Map([[1,[[.2,.8,.4,.9]]]])}).get(1)
 assert(ink.requiresMask&&ink.ink===1&&!ink.fixed)
 assert.equal(pageAlerts({pages:[attendance]}).get(1).requiresMask,true,'tracé manuel sans coordonnées')
 assert.equal(review(attendance.replace(attendees,'').replace(absentees,'')),undefined)
 for(const address of ['M. ou Mme EXEMPLE\n01000 Ville','Mme EXEMPLE\n12 rue du Test\n01000 Ville',
  'Destinataire : M. TEST\n01000 Ville','À l’attention de Mme TEST\n12 rue du Test']){
  for(const text of [address+'\n'+attendance,attendance+'\n'+address]){
   const alert=review(text)
   assert(!alert.fixed&&alert.code==='recipient'&&alert.requiresMask&&alert.zones?.length)
  }
 }
 for(const text of [attendance.replace(title,'Lettre d’accompagnement'),
  attendance.replace('Question 1','12 rue du Test\n01000 Ville\nQuestion 1'),
  attendance.replace('M. ou Mme EXEMPLE','Destinataire : M. ou Mme EXEMPLE')]){
  assert(review(text).requiresMask&&!review(text).fixed)
 }
 for(const text of [attendance+'\nVotre quote-part',attendance+'\nPreuve de dépôt\nContenu du pli\nExpéditeur\nDestinataire']){
  assert(review(text).fixed)
 }
}
assert.equal(analyzePdf({bundle:collectionKind(minutes),pages:[minutes]},'pv.pdf',ex,[],[]).type,'meeting')
const report='Rapport du Conseil syndical\n01.10.40 au 30.09.2041 : Budget voté à 1 800,00 €\nProposition de l’ajuster à 1 600,00 €\n01.10.41 au 30.09.2042 : Proposition de l’ajuster à 1 650,00 €'
const proposals=text=>analyzePdf({bundle:'report',pages:[text]},'rapport.pdf',ex,[],[]).proposals
assert.deepEqual(proposals(report),[{amount:160000,page:1}])
assert.deepEqual(proposals('Rapport préparatoire du conseil syndical\n'+report),[{amount:160000,page:1}])
assert.deepEqual(proposals(report.replace('01.10.40','02.10.40')),[])
assert.deepEqual(proposals('En 2041, proposition de l’ajuster à 1 600,00 €'),[])
const prep='Préparation – réunion du CONSEIL SYNDICAL du 7 décembre 2041\nMembres du CS : Mme Exemple\nComptes - Exercice du 1er octobre 2040 au 30 septembre 2041\nLe montant des dépenses au 30 septembre 2041 s’élève à 1 812.03€ contre 1 745,22€ en N-1.\nLe budget avait été fixé à 1 800€, soit un dépassement budgétaire de 12,03€.'
const reportPdf=(text,second='Contrat de maintenance à renégocier\nBudget voté à 1 800,00 €')=>
 analyzePdf({pages:[text,second]},'Copie collective.pdf',ex,[],[])
for(const heading of [prep,prep.replace('1er','1 er'),prep.replace('1er','1°’').replace('–','-'),prep.replace('– réunion','\nréunion')]){
 const r=reportPdf(heading)
 assert.equal(detect(heading+'\nContrat de maintenance'),'document')
 assert.equal(collectionKind(heading),'report')
 assert.equal(r.type,'document')
 assert.equal(r.council,true)
 assert.equal(r.memberList,true)
 assert.equal(r.approval,undefined)
 assert.deepEqual(r.proposals,[])
 assert.deepEqual(r.drafts.document,[])
 assert.deepEqual(r.figures,{expense:181203,budget:180000,delta:1203,page:1,conflict:false})
}
assert.ok(reportPdf(prep.replace('octobre','novembre')).figures.warning)
assert.ok(reportPdf(prep.replace('12,03€','11,03€')).figures.warning)
assert.ok(reportPdf(prep,prep).figures.warning)
assert.equal(reportPdf(prep.replace('au 30 septembre 2041 s’élève','au 30 septembre 2040 s’élève')).figures.expense,null)
assert.equal(reportPdf(prep+'\nVotre quote-part : 50,00 €').confidential,true)
assert.equal(collectionKind('Facture n° TEST\nRapport du conseil syndical'),null)
assert.equal(collectionKind('Procès-verbal de l’assemblée générale\nRapport du Conseil syndical'),'minutes')
const incomplete=analyzePdf({pages:['Facture n° ABC-443\nTotal TTC : 30,00 EUR']},'pdf.pdf',ex,[],[])
assert.equal(reviewType(incomplete,ex),'document')
assert.equal(incomplete.drafts.expense[0].reference,'ABC-443')
assert.equal(reviewType(reportPdf('Contrat de maintenance\nFournisseur : Test'),ex),'document')
const table=period=>analyzePdf({pages:['Budget initial '+period+'\nEau : 1 200,00 EUR\nTotal du budget : 1 200,00 EUR']},'piece.pdf',ex,['Eau'],[])
assert.equal(table('2040-2041').type,'budget')
for(const dates of ['2039-2040','du 01/10/2040 au 30/06/2041']){
 assert.equal(table(dates).blocked,true)
 assert.deepEqual(table(dates).drafts.budget,[])
}
const decision={page:1,decisionPage:2,amount:160000,revision:true,start:ex.start,end:ex.end}
const pv={type:'meeting',analysis:{decisions:[decision]}}
const attachment={type:'document',analysis:{proposals:proposals(report)}}
const item={vote:{pv,...decision},proposal:{doc:attachment,page:1}}
assert.equal(changedProof(item),undefined)
attachment.skipped=true
assert.match(changedProof(item),/rapport/)
attachment.support=true
assert.equal(changedProof(item),undefined)
pv.analysis.decisions=[{...decision,decisionPage:1}]
assert.match(changedProof(item),/verbal/)
const cell=(s,x,y)=>({s,x,end:x+25,y})
const title=cell('Gestion Exemple',20,785)
const pages=[[title,cell('État des dépenses',20,761),cell('Du 01/10/2040 au 30/09/2041',20,720),
 cell('Montant',280,600),cell('TVA',350,600),cell('60101000 Eau',20,520),
 cell('21/12/2040',10,490),cell('Eau test',80,490),cell('60,00',280,490),cell('10,00',350,490),
 cell('22/12/2040',10,450),cell('Avoir',80,450),cell('-6,00',280,450),
 cell('Total des charges',20,200),cell('54,00',280,200),cell('Tél. 01 99 00 00 00',120,15)]]
const ledger=readLedger(pages,ex,[])
const sameFormat=structuredClone(pages)
sameFormat[0][0].s='Cabinet de gestion fictif'
assert.equal(readLedger(sameFormat,ex,[]).total,'54,00')
assert.equal(readLedger([pages[0].filter(c=>c.s!=='TVA')],ex,[]),null)
assert.equal(readLedger([pages[0].filter(c=>c.s!=='Total des charges')],ex,[]),null)
assert.equal(readLedger([[title,cell('Comparatif budgétaire',20,760),cell('Budget',100,200)]],ex,[]),null)
assert.equal(readLedger([[title,cell('REGUL BUD',20,200),cell('Budget',100,200)]],ex,[]),null)
// Un numéro imprimé complète le ticket sans changer sa référence comptable.
const withCode=token=>{
 const batch=structuredClone(pages)
 batch[0].find(c=>c.s==='Eau test').s='FOURNISSEUR - '+token+' Entretien'
 return readLedger(batch,ex,[]).items[0]
}
for(const [token,wanted] of [
 ['FAC1234','FAC1234'],['FV25/012345','FV25/012345'],['Facture n° 1234','1234'],
 ['FAC n° FA0786','FA0786'],['FAC-1234','FAC-1234'],['FAC 0123','0123'],
 ['FA0786','FA0786'],['9876543210','9876543210'],['INV2026/00234','INV2026/00234'],
 ['NOM AGENCE - 2026RBR12345678','2026RBR12345678'],['EX AUTRE - 12345678','12345678'],
 ['26-05-1103','26-05-1103'],['AGENCE - FAC1234 - FA226','FAC1234']
]){
 const item=withCode(token)
 assert.equal(item.ledgerReference,wanted,token)
 for(const field of ['reference','amount','date'])assert.equal(item[field],ledger.items[0][field],token)
}
for(const token of [
 '01/02/2025','01.02.2025','2025-02-01','2025/2026','2025-2026','T1-2026','01/2025','S1/2025',
 'https://example.org/1234','../FAC1234','FV25/012345.pdf','FV25/12','FV25/2026','FV25//012345',
 'FV25/012345/7','uploads25/123456','26-05-2026'
])assert.equal(withCode(token).ledgerReference,undefined,token)
for(const code of ['FAC1234','FV25/012345']){
 const invoice=analyzePdf({pages:['Facture n° '+code+'\nFournisseur : Atelier fictif\nDate : 21/12/2040\nTotal TTC : 60,00 EUR']},'piece.pdf',ex,[],[])
 assert.equal(invoice.drafts.expense[0].reference,code)
}
const secondFormat=[
 'Régie fictive','Relevé des dépenses 2040-2041',
 'Tiers | N° pièce | Date comptable | Poste | Compte | Montant TTC | Chantier',
 'Atelier | ABC-1 | 21/12/2040 | Eau | 60101000 | 60,00 | ',
 'Atelier | ABC-2 | 22/12/2040 | Eau | 60101000 | -6,00 | ',
 'Entreprise | ABC-3 | 30/12/2040 | Travaux | 67100100 | 10,00 | Portail',
 'Total des dépenses : 64,00 EUR'
].join('\n')
const otherReader=text=>analyzePdf({pages:[text]},'releve-test.pdf',ex,['601 · Eau'],[])
const alternate=otherReader(secondFormat)
assert.equal(reviewType(alternate,ex),'statement')
assert.equal(alternate.currentTotal,5400)
assert.equal(alternate.workTotal,1000)
assert.deepEqual(alternate.drafts.statement.map(x=>[x.reference,x.amount,x.page]),[['ABC-1','60,00',1],['ABC-2','-6,00',1],['ABC-3','10,00',1]])
assert.equal(alternate.drafts.statement[2].workTitle,'Portail')
for(const bad of [secondFormat.replace('Montant TTC','Montant HT'),secondFormat.replace('64,00','64,01'),secondFormat.replace('2040-2041','2039-2040'),secondFormat.replace('Tiers','Compte')]){
 const r=otherReader(bad)
 assert.equal(reviewType(r,ex),'document')
 assert.equal(r.drafts.statement.length,0)
}
assert.equal(otherReader(secondFormat+'\nSolde de votre compte').confidential,true)
assert.deepEqual(ledger.items.map(item=>item.amount),['60,00','-6,00'])
assert.equal(ledger.total,'54,00')
assert(readLedger(pages,{...ex,start:'2040-10-02'},[]).blocked)
assert(readLedger([pages[0].filter(c=>c.y!==450)],ex,[]).blocked)
// Le dernier feuillet mêle des charges ordinaires et un chantier. La liste
// complète doit concorder, sans assimiler le chantier au budget général.
function statementWithWorks(n,offset=0){
 const result=[]
 for(let i=0;i<n;i+=20){
  const cells=pages[0].slice(0,6)
  for(let j=0;j<20&&i+j<n;j++){
   const y=500-j*17
   cells.push(cell('21/12/2040',10,y),cell('Service '+(i+j),75,y),cell('1,00',280,y))
  }
  result.push(cells)
 }
 result.at(-1).push(cell('9200 TVX INSTALLATION CAMERAS',10,165),cell('67100000 Honoraires',10,150),
  cell('13/01/2041',10,140),cell('Syndic fictif',75,140),cell('2,00',280,140),
  cell('67100100 Travaux',10,125),cell('18/02/2041',10,115),cell('Test - 12345 Installation caméra',75,115),cell('80,00',280,115),
  cell('Total des charges',20,90),cell((n+82)+','+String(offset).padStart(2,'0'),280,90))
 return result
}
const mixed=readLedger(statementWithWorks(302),ex,[])
assert.equal(mixed.items.length,304)
assert.equal(mixed.currentTotal,30200)
assert.equal(mixed.workTotal,8200)
assert.equal(mixed.items.at(-1).reference,'12345')
assert.equal(mixed.items.at(-2).workTitle,'Installation de caméras')
assert.match(readLedger(statementWithWorks(302,1),ex,[]).note,/384,01/)
assert.equal(readLedger(statementWithWorks(998),ex,[]).items.length,1000)
assert.match(readLedger(statementWithWorks(999),ex,[]).note,/Limite de 1000/)
const otherJob=statementWithWorks(1)
otherJob[0].find(c=>c.s.startsWith('9200')).s='9300 TVX ASCENSEUR'
assert.equal(readLedger(otherJob,ex,[]).items.at(-1).workTitle,'ASCENSEUR')
const history=[title,cell('Budget',210,590),cell('Du 01/10/2040',210,578),cell('Au 30/09/2041',210,567),cell('REGUL BUD',300,590)]
assert.match(readLedger([history],ex,[]).note,/antérieur/)
assert.equal(readLedger([[cell('Autre modèle',10,740)]],ex,[]),null)

// Une seule lecture, deux ventilations possibles ou une somme contradictoire ne suffisent jamais.
const vector=(a,b,t)=>[a,b,...Array(12).fill(0),t]
const v=vector(100,200,300),alt=vector(150,150,300)
assert.deepEqual(reconcile([v,v,v]).values,v.slice(0,14))
assert.equal(reconcile([v]),null)
assert.equal(reconcile([v,v,alt,alt]),null)
assert.equal(reconcile([v,vector(110,200,300),vector(null,200,300)]),null)
assert.equal(reconcile([v.map((n,i)=>i===14?310:n),vector(100,200,310)]),null)

const start='Vote du budget du 01/10/2040 au 30/09/2041 arrêté à la somme de 1 200,00 €'
const decisions=tail=>analyzePdf({bundle:'minutes',pages:[start,tail]},'assemblee.pdf',ex,[],[]).decisions
assert.deepEqual(decisions('Résolution adoptée'),[{page:1,decisionPage:2,amount:120000,revision:false,start:ex.start,end:ex.end}])
const minute=(text,tail='Résolution adoptée')=>analyzePdf({bundle:'minutes',pages:[text,tail]},'pv.pdf',ex,[],[])
const workDecision="L’assemblée générale décide la réalisation des travaux d’installation de caméras pour un montant de 80,00 € TTC. Date des travaux : 01/04/2041. Appel de fonds le 01/03/2041. Résolution adoptée."
const workFees="Honoraires du syndic pour l’installation de caméras. 10 HT soit 12,00 € TTC. Résolution adoptée."
const agenda="Procès-verbal de l’assemblée générale du 02/02/2041. "
const chantier=minute(agenda+workDecision,workFees)
assert.deepEqual(chantier.work,{title:'Installation de caméras',date:'2041-02-02',plannedDate:'2041-04-01',cost:8000,fee:1200,amount:9200,page:1,feePage:2})
assert.equal(chantier.work.date,chantier.drafts.meeting[0].date)
assert.equal(minute(agenda.replace('2041','2040')+workDecision,workFees).work.date,'2040-02-02')
assert.equal(minute(agenda+workDecision.replace('01/04/2041','01/10/2041'),workFees).work,undefined)
assert.equal(minute(agenda+workDecision.replace('adoptée','rejetée'),workFees).work,undefined)
assert.equal(reviewType(minute(workDecision,workFees),ex),'document')
assert.deepEqual(minute(start.replace('30/09','30/06')).decisions,[])
const spaced=start.replace('du 01/10/2040','d u 1er octobre 2040')
assert.equal(minute(spaced).decisions[0].start,ex.start)
const orderedPV=analyzePdf({bundle:'minutes',pages:[start,'Question n° 4. Résolution adoptée'],
 positions:[[{s:start}],[{s:'Résolution adoptée à la majorité des voix'},{s:'Question n° 4'}]]},'pv.pdf',ex,[],[])
assert.equal(orderedPV.decisions[0].decisionPage,2)
assert.equal(minute(start,'Question n ° 4. Résolution adoptée').decisions.length,0)
assert.equal(minute(start.replace('arrêté','du 01/11/2040 au 30/09/2041 arrêté')).decisions.length,0)
const late=minute(start.replace('01/10/2040','1er novembre 2040'))
assert.equal(late.decisions[0].start,'2040-11-01')
assert.match(late.note,/01\/11\/2040.*01\/10\/2040/)
const accounts="L'Assemblée Générale approuve en la forme, teneur et répartition, les comptes de l'exercice du 01/10/2040 au 30/09/2041. Charges courantes / budget général : Un montant total de 1 056,54€ pour un budget prévisionnel de 1 200,00€."
// Le retrait de la couverture ne doit pas faire perdre le vote. Le retrait
// d'une page de résultat ne doit jamais emprunter celui de la résolution suivante.
const extract=(text,originalPages)=>analyzePdf({bundle:null,originalPages,positions:[[],[]],
 pages:[text,'Résolution adoptée par l’assemblée générale']},'Copie collective.pdf',ex,[],[])
assert.equal(extract(start,[12,13]).decisions[0].decisionPage,2)
assert.deepEqual(extract(start,[12,14]).decisions,[])
assert.deepEqual(extract(start,[]).decisions,[])
assert.equal(extract(accounts,[3,4]).approval.amount,105654)
assert.equal(extract(accounts,[3,5]).approval,null)
assert.deepEqual(minute(accounts).approval,{start:ex.start,end:ex.end,page:1,decisionPage:2,amount:105654,budget:120000})
assert.equal(minute(accounts.replace('01/10/2040','01/11/2040')).approval,null)
assert.equal(minute(accounts.replace('approuve',"n’approuve pas")).approval,null)
assert.equal(minute(accounts+' '+accounts).approval,null)
for(const tail of ['Résolution rejetée','Question n° 4. Résolution adoptée','Résolution non adoptée','Résolution reportée. Résolution adoptée']){
 assert.equal(minute(accounts,tail).approval,null)
}
for(const text of ['','Résolution rejetée','Résolution non adoptée','Question n° 4. Résolution adoptée','Résolution non soumise. Résolution adoptée']){
 assert.deepEqual(decisions(text),[])
}
console.log('Relevé, période, total, ambiguïtés OCR et votes contrôlés sur données fictives.')
