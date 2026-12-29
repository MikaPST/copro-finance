// Une installation SQLite jetable et un faux PHPMailer sans accès réseau.
const assert=require('node:assert/strict')
const {execFileSync,spawn}=require('node:child_process')
const {randomBytes}=require('node:crypto')
const {once}=require('node:events')
const fs=require('node:fs')
const net=require('node:net')
const os=require('node:os')
const path=require('node:path')
const {chromium}=require('playwright')

const php=process.env.TEST_PHP||'php'
const dir=fs.mkdtempSync(path.join(os.tmpdir(),'cf-contacts-'))
const file=name=>path.join(dir,name)
const secret=()=>randomBytes(24).toString('hex')
const adminPassword=secret(),email='membre@example.test',role='copro_finance_coproprietaire'
const probe=net.createServer()
let browser,server,step='initialisation'

// Le double remplace intégralement le transport, y compris si un envoi échoue.
const mailer=String.raw`<?php
namespace PHPMailer\PHPMailer;
#[\AllowDynamicProperties]
final class PHPMailer {
    private array $to=[];
    private string $cid='';
    public function __construct(bool $exceptions) {}
    public function isSMTP(): void {}
    public function isHTML(bool $html): void {}
    public function getSMTPInstance(): object { return new \stdClass(); }
    public function setFrom(string $email,string $name): bool { return true; }
    public function addAddress(string $address): bool { $this->to[]=$address; return true; }
    public function addStringEmbeddedImage(string $data,string $cid): bool {
        if (str_starts_with($data,"\x89PNG")) $this->cid=$cid;
        return true;
    }
    public function send(): bool {
        if (is_file(__DIR__.'/failure')) throw new \RuntimeException('erreur-fictive-du-relais');
        $mail=['to'=>$this->to,'html'=>$this->Body,'text'=>$this->AltBody,'subject'=>$this->Subject,'cid'=>$this->cid];
        return file_put_contents(__DIR__.'/outbox',json_encode($mail,JSON_THROW_ON_ERROR)."\n",FILE_APPEND)!==false;
    }
}
`

;(async()=>{
 probe.listen(0,'127.0.0.1')
 await once(probe,'listening')
 const address='127.0.0.1:'+probe.address().port,origin='http://'+address
 const env={...process.env,COPRO_FINANCE_CONFIG:file('local.php'),COPRO_FINANCE_APP:path.resolve('app'),COPRO_FINANCE_DOCKER:'0'}
 execFileSync(php,['tests/contacts-fixture.php',dir,origin],{input:adminPassword,env,stdio:'pipe'})
 fs.writeFileSync(file('local.php'),"<?php return ['mailer_autoload'=>__DIR__.'/fixture.php'] + (require __DIR__.'/config.php');")
 fs.writeFileSync(file('fixture.php'),mailer)
 const logo=execFileSync(php,['-r','imagepng(imagecreatetruecolor(16,16));'],{env,stdio:'pipe'}).toString('base64')
 fs.writeFileSync(file('branding.json'),JSON.stringify({
  name:'Horizon Finance',residence:'Les Jardins',theme:'ocean',rev:1,logo:'data:image/png;base64,'+logo
 }))
 probe.close()
 await once(probe,'close')
 server=spawn(php,['-S',address,'-t','public'],{env,windowsHide:true,stdio:'ignore'})
 browser=await chromium.launch({channel:'chrome',headless:true})
 const errors=[]
 const open=async(width=1220)=>{
  const p=await browser.newPage({locale:'fr-FR',viewport:{width,height:820}})
  p.setDefaultTimeout(12000)
  p.on('pageerror',e=>{
   const source=e.stack?.match(/\/assets\/([a-z0-9.-]+\.js)(?:\?[^:\n]+)?:(\d+)/i)
   errors.push('JavaScript · '+step+(source?' · '+source[1]+':'+source[2]:''))
  })
  // La synchronisation renvoie au serveur l'empreinte de l'état déjà reçu.
  // Vérifier sa valeur, car un jeton d'invitation a lui aussi 64 caractères.
  const stamps=new Set()
  p.on('response',async response=>{
   const url=new URL(response.url())
   if(url.origin!==origin||url.searchParams.get('action')!=='state'||!response.ok())return
   const data=await response.json().catch(()=>null)
   if(/^[a-f0-9]{64}$/.test(data?.stamp))stamps.add(data.stamp)
  })
  await p.route('**/*',route=>{
   const url=new URL(route.request().url())
   const params=url.searchParams
   if(params.get('action')==='state'&&params.getAll('stamp').length===1&&stamps.has(params.get('stamp')))params.delete('stamp')
   if(url.origin!==origin||/[a-f0-9]{64}/.test(url.search)){
    const type=url.origin!==origin?'origine externe':'paramètre confidentiel'
    const resource=route.request().resourceType()
    errors.push(type+' · '+resource+' · '+url.protocol+' · '+step)
    return route.abort()
   }
   return route.continue()
  })
  return p
 }
 const submit=p=>p.locator('#login-form [type=submit]').click()
 const login=async(p,address,password)=>{
  await p.goto(origin)
  await p.locator('#email').fill(address)
  await p.locator('#password').fill(password)
  await submit(p)
  await p.locator('.local-signout').waitFor()
 }
 const api=action=>origin+'/?action='+action+'&exercise=2040-2041'
 const state=p=>p.request.get(api('state'))
 const admin=await open()
 const directory=async()=>await (await admin.request.get(api('localUsers'))).json()
 const link=(to,purpose)=>{
  const message=JSON.parse(fs.readFileSync(file('outbox'),'utf8'))
  fs.unlinkSync(file('outbox'))
  assert.deepEqual(message.to,[to])
  assert(message.subject.startsWith('Horizon Finance')&&message.html.includes('#123951'))
  assert(message.cid==='copro-logo'&&message.html.includes('cid:'+message.cid))
  const url=message.text.split(/\r?\n/).find(line=>line.startsWith(origin+'/?action=redeem#'+purpose+'='))
  assert(url&&message.html.includes('href="'+url+'"'))
  const token=url.split('#')[1].split('=')[1]
  assert(/^[a-f0-9]{64}$/.test(token))
  for(const name of fs.readdirSync(dir)){
   if(fs.statSync(file(name)).isFile())assert(!fs.readFileSync(file(name)).includes(token))
  }
  return url
 }
 // Vérifier la durée puis avancer l’échéance dans le seul index de recette.
 const expire=(account,ttl)=>{
  const index=file('local-access.sqlite')
  assert(fs.existsSync(index))
  execFileSync(php,['-r',`
   $db=new PDO('sqlite:'.$argv[1]);
   $query=$db->prepare('SELECT expires FROM links WHERE account=?');
   $query->execute([$argv[2]]);
   $remaining=(int)$query->fetchColumn()-time();
   if ($remaining<((int)$argv[3])-120 || $remaining>(int)$argv[3]) exit(2);
   $db->prepare('UPDATE links SET expires=? WHERE account=?')->execute([time()-1,$argv[2]]);
  `,index,String(account),String(ttl)],{env,stdio:'pipe'})
 }

 step='comptes existants et SMTP désactivé'
 await admin.goto(origin)
 assert(await admin.locator('#forgot-link').isHidden())
 await login(admin,'administrator@example.test',adminPassword)
 assert.equal((await directory()).canInvite,false)
 const {nonce}=await (await state(admin)).json()
 const post=(action,data)=>admin.request.post(api(action),{headers:{Origin:origin,'X-Finance-Nonce':nonce},data})
 assert.equal((await post('smtpSave',{enabled:true,host:'127.0.0.1',port:1,security:'smtps',
  username:'',fromEmail:'contact@example.test',fromName:'',rev:0})).status(),200)
 assert.equal((await directory()).canInvite,true)
 await admin.goto(origin+'/?exercise=2040-2041#admin')
 const d=admin.locator('#dialog')
 const field=name=>d.locator('[name='+name+']')
 const row=d.locator('.accounts-directory li').filter({hasText:email})
 await admin.locator('[data-act=localUsers]').click()
 const save=async action=>{
  await field('adminPassword').fill(adminPassword)
  const [response]=await Promise.all([
   admin.waitForResponse(r=>new URL(r.url()).searchParams.get('action')===action),
   d.locator('footer .primary').click()
  ])
  assert.equal(response.status(),200)
  return response.json()
 }
 const details=async(address,first='Éva-Lou',last='de La Tour')=>{
  await d.locator('[data-create]').click()
  await field('firstName').fill(first)
  await field('lastName').fill(last)
  await field('email').fill(address)
  await field('role').selectOption(role)
  assert(await field('invite').isChecked())
 }
 const pending=data=>{
  const user=data.users.find(u=>u.email===email)
  assert.equal(user.firstName,'Éva-Lou')
  assert.equal(user.lastName,'de La Tour')
  assert.equal(user.name,'Éva-Lou de La Tour')
  assert(user.enabled&&user.mustChange&&user.invitation==='pending')
  assert(!/temporaryPassword|password_hash|token|digest|[a-f0-9]{64}/i.test(JSON.stringify(data)))
 }
 step='création et invitation par défaut'
 await details(email)
 const created=await save('localUserCreate')
 assert.equal(created.invitationSent,true)
 pending(created)
 await row.getByText('Invitation en attente',{exact:true}).waitFor()
 const first=link(email,'activation')
 step='renvoi et maintien des noms composés'
 await row.locator('[data-invite]').click()
 const resent=await save('localUserInvite')
 assert.equal(resent.invitationSent,true)
 const current=link(email,'activation')
 assert(first!==current)
 pending(await directory())

 const redeem=async(url,password,ok)=>{
  const p=await open(375)
  await p.goto(url)
  await p.locator('#repeated').waitFor()
  assert(!new URL(p.url()).hash&&!((await p.content()).includes(url.split('#')[1].split('=')[1])))
  assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth))
  await p.locator('#password').fill(password)
  await p.locator('#repeated').fill(password)
  const [response]=await Promise.all([
   p.waitForResponse(r=>r.request().method()==='POST'&&r.url()===origin+'/?action=redeem'),
   submit(p)
  ])
  assert(ok?response.status()===204:response.status()>=400&&response.status()<500)
  if(ok)await p.locator('#email').waitFor()
  else await p.locator('.login-content [role=alert]').first().waitFor()
  assert.equal((await state(p)).status(),401)
  await p.close()
 }
 step='annulation du lien précédent'
 await redeem(first,secret(),false)
 const password=secret()
 step='activation et usage unique'
 const preview=await open()
 await preview.goto(current.split('#')[0])
 await preview.locator('#redeem-error').waitFor()
 assert(await preview.locator('#repeated').isHidden())
 await preview.close()
 await redeem(current,password,true)
 await redeem(current,secret(),false)
 const member=await open()
 await login(member,email,password)
 assert.equal((await member.request.get(api('localUsers'))).status(),403)
 const active=(await directory()).users.find(u=>u.email===email)
 assert(active.enabled&&!active.mustChange&&!active.invitation)
 const refused=await post('localUserInvite',{id:active.id,rev:active.rev,adminPassword})
 assert(refused.status()>=400&&refused.status()<500)
 assert(!fs.existsSync(file('outbox')))

 step='récupération avec réponse neutre'
 const forgot=async address=>{
  const p=await open(375)
  await p.goto(origin)
  await p.locator('#forgot-link').click()
  await p.locator('#email').fill(address)
  await submit(p)
  const status=await p.locator('.login-content [role=status]').first().innerText()
  await p.close()
  return status
 }
 const unknown=await forgot('absent@example.test')
 assert(unknown&&!fs.existsSync(file('outbox')))
 assert.equal(await forgot(email),unknown)
 step='expiration de la récupération après 30 minutes'
 const stale=link(email,'recuperation')
 expire(active.id,30*60)
 await redeem(stale,secret(),false)
 assert.equal(await forgot(email),unknown)
 const recovery=link(email,'recuperation')
 await member.goto(recovery)
 await member.locator('.login-content [role=status]').waitFor()
 assert(!new URL(member.url()).hash&&await member.locator('#repeated').isHidden())
 assert.equal((await state(member)).status(),200)
 step='changement de mot de passe et révocation des sessions'
 const next=secret()
 await redeem(recovery,next,true)
 assert.equal((await state(member)).status(),401)
 await redeem(recovery,secret(),false)
 await login(member,email,next)

 step='échec du relais et nouvel envoi'
 const retry='autre@example.test'
 const rejected=d.locator('.accounts-directory li').filter({hasText:retry})
 fs.writeFileSync(file('failure'),'')
 await details(retry,'Léo','Pin')
 const failed=await save('localUserCreate')
 assert.equal(failed.invitationSent,false)
 assert(!JSON.stringify(failed).includes('erreur-fictive-du-relais'))
 assert.equal(failed.users.find(u=>u.email===retry).invitation,'failed')
 await d.locator('.accounts-feedback[role=alert]').waitFor()
 await rejected.getByText('Échec de l’envoi',{exact:true}).waitFor()
 fs.unlinkSync(file('failure'))
 await rejected.locator('[data-invite]').click()
 const result=await save('localUserInvite')
 assert.equal(result.invitationSent,true)
 step='expiration de l’invitation après 24 heures'
 const expired=link(retry,'activation')
 const waiting=result.users.find(u=>u.email===retry)
 expire(waiting.id,24*3600)
 assert.equal((await directory()).users.find(u=>u.email===retry).invitation,'expired')
 await redeem(expired,secret(),false)
 step='désactivation après renvoi'
 await rejected.locator('[data-invite]').click()
 const renewed=await save('localUserInvite')
 assert.equal(renewed.invitationSent,true)
 const blocked=link(retry,'activation')
 const target=renewed.users.find(u=>u.email===retry)
 assert.equal((await post('localUserUpdate',{id:target.id,rev:target.rev,email:retry,role,firstName:'Léo',
  lastName:'Pin',enabled:false,adminPassword})).status(),200)
 await redeem(blocked,secret(),false)
 assert.equal(await forgot(retry),unknown)

 step='mot de passe provisoire sur choix explicite'
 await details('manuel@example.test')
 await field('invite').uncheck()
 const manual=await save('localUserCreate')
 assert(manual.temporaryPassword&&manual.temporaryPassword===await field('secret').inputValue())
 assert(!fs.existsSync(file('outbox')))
 if(errors.length)step=Array.from(new Set(errors)).join(' / ')
 assert.deepEqual(errors,[])
 console.log('Comptes locaux · invitations, renvoi, activation, récupération, révocation, envoi manuel et échec SMTP validés')
})().catch(err=>{
 // Aucun contenu des courriels, des réponses ou des formulaires dans les journaux CI.
 const line=err.stack?.match(/local-invitations\.cjs:(\d+)/)?.[1]
 console.error('Échec · '+step+' · '+err.name+' · ligne '+(line||'?'))
 process.exitCode=1
}).finally(async()=>{
 if(browser)await browser.close()
 if(server&&server.exitCode===null){const exit=once(server,'exit');server.kill();await exit}
 if(probe.listening)probe.close()
 fs.rmSync(dir,{recursive:true,force:true,maxRetries:3})
})
