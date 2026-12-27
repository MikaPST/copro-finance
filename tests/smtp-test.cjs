// SMTP de recette strictement local, certificat éphémère, boîte simulée en mémoire.
const assert=require('node:assert/strict')
const {chromium}=require('playwright')
const {execFileSync,spawn}=require('node:child_process')
const path=require('node:path')
const fs=require('node:fs')
const os=require('node:os')
const {randomBytes}=require('node:crypto')
const net=require('node:net')
const tls=require('node:tls')
const {once}=require('node:events')
const php=process.env.TEST_PHP||'php'
const isolated=fs.mkdtempSync(path.join(os.tmpdir(),'cf-contacts-'))
const password=randomBytes(32).toString('hex'), secret=randomBytes(30).toString('hex')
const sender='smtp@example.test',recipient='reception@example.test'
const received=[],servers=[],clients=new Set()
let browser,server
async function listen(s){
 servers.push(s)
 s.listen(0,'127.0.0.1')
 await once(s,'listening')
 return s.address().port
}
function relay(socket){
 clients.add(socket)
 socket.on('close',()=>clients.delete(socket))
 socket.on('error',()=>{})
 let buffer='',stage='hello',message=[],to=''
 const reply=text=>socket.write(text+'\r\n')
 reply('220 localhost ESMTP')
 socket.on('data',chunk=>{
  buffer+=chunk.toString()
  while(buffer.includes('\r\n')){
   const pos=buffer.indexOf('\r\n'),line=buffer.slice(0,pos)
   buffer=buffer.slice(pos+2)
   if(stage==='data'){
    if(line!=='.'){message.push(line);continue}
    received.push({to,body:message.join('\n')})
    stage='end'
    reply('250 queued')
   }else if(line==='QUIT'){socket.end('221 bye\r\n');return}
   else if(line.startsWith('EHLO '))reply('250-localhost\r\n250 AUTH LOGIN')
   else if(line==='AUTH LOGIN'){stage='user';reply('334 VXNlcm5hbWU6')}
   else if(stage==='user'&&line===Buffer.from(sender).toString('base64')){stage='pass';reply('334 UGFzc3dvcmQ6')}
   else if(stage==='pass'&&line===Buffer.from(secret).toString('base64')){stage='from';reply('235 welcome')}
   else if(stage==='from'&&line==='MAIL FROM:<'+sender+'>'){stage='to';reply('250 ok')}
   else if(stage==='to'&&line==='RCPT TO:<'+recipient+'>'){stage='ready';to=line;reply('250 ok')}
   else if(stage==='ready'&&line==='DATA'){stage='data';reply('354 send')}
   else reply('535 diagnostic-prive-fictif')
  }
 })
}
;(async()=>{
 const probe=net.createServer()
 const address='127.0.0.1:'+await listen(probe),url='http://'+address
 execFileSync(php,['tests/contacts-fixture.php',isolated,url],{input:password})
 fs.writeFileSync(path.join(isolated,'portal-updates.json'),JSON.stringify({checked:new Date().toISOString()}))
 const cnf=path.join(isolated,'openssl.cnf'),ca=path.join(isolated,'ca.crt')
 fs.writeFileSync(cnf,['[req]','distinguished_name=subject','[subject]','[server]',
  'basicConstraints=critical,CA:FALSE','keyUsage=critical,digitalSignature,keyEncipherment',
  'extendedKeyUsage=serverAuth','subjectAltName=IP:127.0.0.1',''].join('\n'))
 const pair=JSON.parse(execFileSync(php,['-r',`
  $opts=['config'=>$argv[1],'digest_alg'=>'sha256','private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA];
  $key=openssl_pkey_new($opts);
  $csr=openssl_csr_new(['commonName'=>'127.0.0.1'],$key,$opts);
  $crt=openssl_csr_sign($csr,null,$key,1,$opts+['x509_extensions'=>'server'],random_int(1,PHP_INT_MAX));
  if(!openssl_x509_export($crt,$pem)||!openssl_pkey_export($key,$private,null,$opts))exit(2);
  echo json_encode(['cert'=>$pem,'key'=>$private],JSON_THROW_ON_ERROR);
 `,cnf],{encoding:'utf8'}))
 fs.writeFileSync(ca,pair.cert)
 const fake=tls.createServer(pair,relay)
 const port=await listen(fake)
 const env={...process.env,COPRO_FINANCE_CONFIG:path.join(isolated,'config.php'),COPRO_FINANCE_DOCKER:'0'}
 probe.close()
 await once(probe,'close')
 server=spawn(php,['-d','openssl.cafile="'+ca.replaceAll('\\','/')+'"','-S',address,'-t','public'],{env,windowsHide:true,stdio:'ignore'})
 browser=await chromium.launch({channel:'chrome',headless:true})
 const p=await browser.newPage({locale:'fr-FR',viewport:{width:1250,height:840}})
 p.setDefaultTimeout(12000)
 const errors=[]
 p.on('pageerror',err=>errors.push(err.message))
 await p.route('**/*',route=>new URL(route.request().url()).origin===url?route.continue():route.abort())
 await p.goto(url)
 await p.locator('#login-form #email').fill('administrator@example.test')
 await p.locator('#login-form input[type=password]').fill(password)
 await Promise.all([p.waitForNavigation(),p.locator('#login-form').evaluate(form=>form.requestSubmit())])
 await p.goto(url+'/?exercise=2040-2041#admin')
 await p.locator('[data-admin-section=services]').click()
 const d=p.locator('#dialog'),field=name=>d.locator('[name='+name+']')
 const open=async()=>{await p.getByRole('button',{name:'Configurer le SMTP'}).click();await d.waitFor({state:'visible'})}
 const settings=async()=>await (await p.request.get(url+'/?action=smtpSettings')).json()
 const send=d.locator('[data-smtp-test]'),email=d.locator('[data-smtp-recipient]')
 const status=d.locator('[data-smtp-status]')
 const attempt=async(expected,enter=false)=>{
  const response=p.waitForResponse(r=>new URL(r.url()).searchParams.get('action')==='smtpTest')
  if(enter)await email.press('Enter')
  else await send.click()
  const r=await response, body=await r.text()
  assert(![secret,recipient,'diagnostic-prive-fictif'].some(text=>body.includes(text)))
  assert.equal(r.status(),expected,JSON.parse(body).error)
  await d.locator('[data-kind='+(expected===200?'success':'error')+']').waitFor()
  assert(await d.isVisible() && await send.isEnabled())
  if(expected===200)assert.match(await status.textContent(),/accepté/)
 }
 assert.equal((await p.request.get(url+'/?action=smtpTest')).status(),405)
 assert.equal((await p.request.post(url+'/?action=smtpTest',{data:{}})).status(),403)
 await open()
 await field('port').fill('465')
 await d.locator('.smtp-hint').waitFor()
 await field('security').selectOption('smtps')
 assert(await d.locator('.smtp-hint').isHidden())
 await field('port').fill(String(port))
 await field('host').fill('127.0.0.1')
 await field('fromEmail').fill(sender)
 await field('username').fill(sender)
 await field('password').fill(secret)
 await email.fill('invalide')
 await send.click()
 assert.match(await status.textContent(),/adresse de test valide/)
 assert.equal(received.length,0)
 await email.fill(recipient)
 await attempt(200,true)
 assert.equal(received.length,1)
 assert.equal((await settings()).rev,0)
 assert(!fs.existsSync(path.join(isolated,'.smtp.key')))
 assert(!(await field('enabled').isChecked()))
 await field('enabled').check()
 const saveRequest=p.waitForRequest(r=>new URL(r.url()).searchParams.get('action')==='smtpSave')
 await d.locator('.button-confirm').click()
 assert(!(await saveRequest).postData().includes(recipient))
 await d.waitFor({state:'hidden'})
 const saved=await settings()
 assert.equal(saved.rev,1)
 assert(saved.hasPassword && !JSON.stringify(saved).includes(secret))
 await open()
 assert.equal(await email.inputValue(),'')
 assert.equal(await field('password').inputValue(),'')
 fs.writeFileSync(path.join(isolated,'branding.json'),JSON.stringify({
  name:'Horizon Finance',residence:'Les Jardins',theme:'ocean',rev:1,logo:''
 }))
 await email.fill(recipient)
 await attempt(200)
 assert.equal(received.length,2)
 assert(received[0].body.includes('Copro Finance')&&received[0].body.includes('#103F36'))
 assert.match(received[1].body,/^From: Horizon Finance <smtp@example\.test>$/m)
 assert(received[1].body.includes('#123951')&&received[1].body.includes('Horizon Finance'))
 assert(!received[1].body.includes('Copro Finance'))
 for(const message of received){
  assert.equal(message.to,'RCPT TO:<'+recipient+'>')
  assert.match(message.body,/multipart\/alternative/i)
  assert.match(message.body,/text\/plain/i)
  assert.match(message.body,/text\/html/i)
  assert(!message.body.includes(secret) && !/attachment|https?:\/\//i.test(message.body))
 }
 for(const width of [1250,375]){
  await p.setViewportSize({width,height:820})
  assert(await d.evaluate(el=>el.scrollWidth<=el.clientWidth+1))
  if(process.env.CF_SMTP_PREVIEW)await d.screenshot({path:path.join(process.env.CF_SMTP_PREVIEW,'smtp-'+width+'.png')})
 }
 await field('password').fill('refus-fictif')
 await attempt(502)
 assert.match(await status.textContent(),/Envoi impossible/)
 await attempt(429)
 assert.equal(received.length,2)
 assert.deepEqual(await settings(),saved)
 for(const f of fs.readdirSync(isolated)){
  const file=path.join(isolated,f)
  if(fs.statSync(file).isFile()){
   const bytes=fs.readFileSync(file)
   assert(!bytes.includes(recipient) && !bytes.includes(secret))
  }
 }
 assert.deepEqual(errors,[])
 console.log('SMTP · Chrome, destinataire unique, TLS vérifié, 2 messages locaux, secret réutilisé, refus et limite OK')
})().catch(err=>{console.error(err);process.exitCode=1}).finally(async()=>{
 if(browser)await browser.close()
 if(server&&server.exitCode===null){const exit=once(server,'exit');server.kill();await exit}
 for(const s of clients)s.destroy()
 for(const s of servers)if(s.listening)s.close()
 fs.rmSync(isolated,{recursive:true,force:true,maxRetries:3})
})
