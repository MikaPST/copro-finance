<?php
declare(strict_types=1);
namespace CoproFinance;

final class Portal {
    public function __construct(public Store $s,public Identity $user) {}

    public function years(): array {
        ensure(!$this->user->syndic,'Accès refusé',403);
        if ($this->user->edit) return $this->s->all('SELECT id,title,start,end,scope,state,rev,actual_status FROM exercises ORDER BY id DESC');
        $list=[];
        foreach ($this->s->all("SELECT json_extract(p.body,'$.exercise') AS metadata FROM publications p JOIN exercises e ON e.id=p.exercise WHERE e.state<>'Archivé' AND p.rev=(SELECT max(rev) FROM publications WHERE exercise=p.exercise) ORDER BY e.id DESC") as $row) {
            $list[]=decode($row['metadata']);
        }
        return $list;
    }

    public function published(string $year): array {
        ensure(!$this->user->syndic,'Accès refusé',403);
        $p=$this->s->one("SELECT body FROM publications JOIN exercises e ON e.id=exercise WHERE exercise=? AND e.state<>'Archivé' ORDER BY publications.rev DESC LIMIT 1",[$year]);
        ensure((bool)$p,'Publication indisponible',404);
        return Publication::visible(decode($p['body']),DocumentLibrary::restricted($this->s,$year));
    }

    public function view(string $year): array {
        if (!$this->user->edit) return $this->published($year);
        $exercise=$this->s->year($year);
        $initial=decode($exercise['initial']);
        unset($exercise['initial'],$exercise['fingerprint']);
        $records=[];
        foreach ($this->s->all('SELECT kind,id,data,author,changed,rev FROM records WHERE exercise=? AND deleted=0 ORDER BY changed DESC,rowid DESC',[$year]) as $r) {
            $r['data']=decode($r['data']);
            $records[$r['kind']][]=$r;
        }
        return ['exercise'=>$exercise,'initial'=>$initial,'fields'=>Fields::read($this->s,$year,$initial),'records'=>$records];
    }

    public function create(array $p): array {
        $this->user->administrator();
        $year=plain($p['id']??null,9);
        ensure((bool)preg_match('/^\d{4}-\d{4}$/D',$year),'Identifiant attendu AAAA-AAAA');
        ensure(!$this->s->one('SELECT id FROM exercises WHERE id=?',[$year]),'Exercice déjà présent',409);
        $start=dateISO($p['start']??null);
        $end=dateISO($p['end']??null);
        ensure($start<$end && $year===substr($start,0,4).'-'.substr($end,0,4),'Dates incompatibles avec l’exercice');
        $initial=['version'=>1,'items'=>[],'documents'=>[],'documentChecks'=>[],'sources'=>[],'generalNotes'=>'',
            'budgets'=>[null,null,null,null],'charts'=>[],'budgetRows'=>[],'summary'=>'','title'=>plain($p['title']??null)];
        if (!empty($p['copy'])) {
            $from=plain($p['copy']);
            $old=decode($this->s->year($from)['initial']);
            $initial['documents']=$old['documents'];
            $initial['documentChecks']=array_fill(0,count($old['documents']),false);
            $names=array_column($old['budgetRows']??[],0);
            foreach ($this->s->all("SELECT data FROM records WHERE exercise=? AND kind='budget' AND deleted=0",[$from]) as $r) $names[]=decode($r['data'])['category'];
            foreach (array_unique($names) as $name) $initial['budgetRows'][]=[$name,null,null,null];
        }
        $last=$this->s->one("SELECT max(rev) rev FROM audit WHERE exercise=? AND action='suppression' AND target='exercice'",[$year]);
        $rev=1+(int)($last['rev']??0);
        $this->s->run('INSERT INTO exercises(id,title,start,end,scope,initial,rev) VALUES(?,?,?,?,?,?,?)',
            [$year,$initial['title'],$start,$end,plain($p['scope']??'',500,false),encode($initial),$rev]);
        $this->s->audit($year,$this->user,'création','exercice',$rev);
        return ['id'=>$year];
    }

    public function metadata(string $year,array $p): array {
        $this->user->administrator();
        $e=$this->s->year($year);
        ensure($e['state']!=='Archivé','Archive',403);
        ensure($e['rev']===($p['rev']??null),'Exercice modifié',409);
        $start=dateISO($p['start']??null);
        $end=dateISO($p['end']??null);
        ensure($start<$end && $year===substr($start,0,4).'-'.substr($end,0,4),'Dates incompatibles avec l’exercice');
        $status=$p['actual_status']??'';
        ensure(in_array($status,['À vérifier','Partiel','Approuvé'],true),'Statut inconnu');
        if ($status==='Approuvé') ensure(Finance::totals($this->view($year))['budgets'][1]!==null,'Réalisé manquant');
        if ($status!=='Approuvé'||$e['actual_status']!=='Approuvé'||$start!==$e['start']||$end!==$e['end']) {
            $this->s->run("UPDATE exercises SET initial=json_remove(initial,'$.evidence.accountsApproval') WHERE id=? AND json_type(initial,'$.evidence.accountsApproval') IS NOT NULL",[$year]);
        }
        if ($e['state']==='Publié') ExerciseReopening::clear($this->s,$year);
        $this->s->run("UPDATE exercises SET title=?,start=?,end=?,scope=?,actual_status=?,state='Brouillon',rev=rev+1 WHERE id=?",
            [plain($p['title']??null),$start,$end,plain($p['scope']??'',500,false),$status,$year]);
        $this->s->audit($year,$this->user,'métadonnées','exercice',$e['rev']+1);
        return ['rev'=>$e['rev']+1];
    }

    public function transition(string $year,array $p): array {
        $state=$p['state']??'';
        $this->user->editor();
        if (!$this->user->admin) {
            ensure($state==='Brouillon' && ExerciseReopening::allowed($this->s,$year,$this->user),
                'Seul un administrateur ou un membre du conseil autorisé peut rouvrir cet exercice.',403);
        }
        $row=$this->s->year($year);
        $reopen=$row['state']==='Publié' && $state==='Brouillon';
        if (!$reopen) $this->user->administrator();
        ensure($row['rev']===($p['rev']??null),'La version a changé, relire avant validation',409);
        $allowed=['Brouillon'=>['En validation','Archivé'],'En validation'=>['Publié','Brouillon'],'Publié'=>['Brouillon','Archivé'],'Archivé'=>[]];
        $refresh=($p['refresh']??false)===true;
        $previous=null;
        if ($refresh) {
            ensure($row['state']==='Publié' && $state==='Publié','Seul un exercice publié peut être actualisé',409);
            $previous=$this->published($year);
            ensure($previous['exercise']['rev']===$row['rev'],'La publication a changé. Relisez l’exercice.',409);
            ensure(!isset($previous['financialSummary']),'Les indicateurs sont déjà à jour.',409);
        } else {
            ensure(in_array($state,$allowed[$row['state']],true),'Transition interdite',409);
        }
        if ($reopen || in_array($state,['Publié','Archivé'],true)) ensure(($p['confirm']??false)===true,'Validation explicite requise');
        if ($row['state']==='Publié') ExerciseReopening::clear($this->s,$year);
        $rev=$row['rev']+1;
        $this->s->run('UPDATE exercises SET state=?,rev=? WHERE id=?',[$state,$rev,$year]);
        if ($state==='Archivé' && $this->s->hasTable('action_shares')) {
            $this->s->run('DELETE FROM action_shares WHERE exercise=?',[$year]);
        }
        if ($state==='Publié') {
            $body=Publication::snapshot($this->view($year),$previous);
            $this->s->run('INSERT INTO publications VALUES(?,?,?,?,?)',[$year,$rev,encode($body),$this->user->id,now()]);
        }
        $this->s->audit($year,$this->user,$refresh?'Actualisation des indicateurs':($reopen?'Retour en brouillon':$state),'exercice',$rev);
        return ['rev'=>$rev,'state'=>$state];
    }
}
