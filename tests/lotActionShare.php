<?php
declare(strict_types=1);
namespace CoproFinance;

(static function (string $root): void {
    $base=$root.'/task-public';
    mkdir($base,0700);
    $s=new Store($base,true);
    $s->tx(fn()=>$s->schema());
    $year='2040-2041';
    $admin=new Portal($s,new Identity(1,['administrator']));
    $cs=new Portal($s,new Identity(2,['copro_finance_conseil_syndical']));
    $s->tx(fn()=>$admin->create(['id'=>$year,'title'=>'TEST_INTERNE','start'=>'2040-10-01','end'=>'2041-09-30']));
    $save=fn()=>$s->tx(fn()=>Records::save($admin,$year,['kind'=>'action','rev'=>0,'data'=>[
        'title'=>'Porte du hall','owner'=>'TEST_INTERNE','description'=>'Reprendre la peinture.','priority'=>'Normale',
        'due'=>'2041-03-10','status'=>'À faire','labels'=>'Bâtiment A','checklist'=>'[ ] TEST_INTERNE']]));
    $task=$save();
    $manage=fn($p)=>$s->tx(fn()=>ActionShare::manage($admin,$year,$p));
    $status=fn()=>$manage(['mode'=>'status']);
    $args=fn()=>['scope'=>'board','hours'=>1,'previous'=>$status()['id'],'exerciseRev'=>$s->year($year)['rev']];
    $link=static function () use ($manage,$args): array {
        $p=$args();
        $preview=$manage(['mode'=>'preview']+$p);
        return $manage(['mode'=>'create','confirm'=>true,'proof'=>$preview['proof']]+$p);
    };
    ok($status()['id']==='','partage des actions désactivé à l’ouverture');
    rejects(403,fn()=>ActionShare::manage($cs,$year,['mode'=>'status']),'partage réservé aux administrateurs');
    rejects(422,fn()=>$manage(['mode'=>'preview','hours'=>0]+$args()),'pas de lien sans expiration');
    rejects(409,fn()=>$manage(['mode'=>'create','confirm'=>true]+$args()),'aperçu obligatoire');
    rejects(409,fn()=>$manage(['mode'=>'preview','cards'=>[['id'=>'inconnue','label'=>'Hall']]]+$args()),'refus de tâche hors sélection');
    $p=$args();
    rejects(409,fn()=>$manage(['mode'=>'preview','scope'=>'limited']+$p),'Aucune extension implicite du contenu depuis un ancien client');
    rejects(409,fn()=>$manage(['mode'=>'preview','cards'=>[['id'=>$task['id'],'label'=>'Hall']]]+$p),'Aucun intitulé de substitution admis');
    $preview=$manage(['mode'=>'preview']+$p);
    $card=['title'=>'Porte du hall','status'=>0,'description'=>'Reprendre la peinture.','labels'=>[['name'=>'Bâtiment A','color'=>'']]];
    ok($preview['snapshot']['cards']===[$card] && !str_contains(encode($preview),'TEST_INTERNE'),
       'Titre, statut, description et étiquettes repris directement sans nom du responsable ni étapes');
    $create=['mode'=>'create','confirm'=>true,'proof'=>$preview['proof']]+$p;
    rejects(409,fn()=>$manage(['hours'=>720]+$create),'impossible de prolonger la durée après aperçu');
    $save();
    rejects(409,fn()=>$manage($create),'aperçu périmé après modification');
    $first=$link();
    $visible=ActionShare::read($s,$first['token']);
    $dashboard=$visible['snapshot']['stats'];
    ok($dashboard['undated']===0 && !$dashboard['high'] && $dashboard['late']===($dashboard['today']>'2041-03-10'?2:0),'KPI du lien sur la situation au jour de la validation');
    ok($visible['snapshot']===['year'=>$year,'counts'=>[2,0,0],'months'=>['2041-03'=>[2,0,0]],'cards'=>[$card,$card],'scope'=>'board','stats'=>$dashboard]
      && !str_contains(encode($s->all('SELECT * FROM action_shares')),$first['token']),'tableau entier, aucun secret en clair');
    $second=$link();
    rejects(404,fn()=>ActionShare::read($s,$first['token']),'le remplacement invalide l’ancien lien');
    $s->run('UPDATE action_shares SET expires=0');
    rejects(404,fn()=>ActionShare::read($s,$second['token']),'expiration vérifiée côté serveur');
    $third=$link();
    $toggle=static function (bool $on) use ($s,$admin): void {
        $module=Modules::settings($s);
        $module['enabled']['action']=$on;
        $s->tx(fn()=>Modules::save($admin,$module+['confirm'=>true]));
    };
    $toggle(false);
    $toggle(true);
    rejects(404,fn()=>ActionShare::read($s,$third['token']),'la réactivation du Kanban ne rouvre aucun ancien partage');
    $last=$link();
    $s->tx(fn()=>$admin->transition($year,['rev'=>$s->year($year)['rev'],'state'=>'Archivé','confirm'=>true]));
    rejects(404,fn()=>ActionShare::read($s,$last['token']),'l’archivage ferme le partage public');
})($root);
