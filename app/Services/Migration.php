<?php
declare(strict_types=1);
namespace CoproFinance;

final class Migration {
    public static function validate(array $v): void {
        foreach (['items','documents','documentChecks','sources'] as $k) ensure(is_array($v[$k]??null),'Section absente ou invalide : '.$k);
        ensure(array_is_list($v['items']) && array_is_list($v['documents']) && count($v['documents'])===count($v['documentChecks']),'Index des justificatifs incohérents');
        foreach ($v['documents'] as $i=>$label) {
            plain($label,3000);
            ensure(is_bool($v['documentChecks'][$i]??null),'Case non booléenne');
        }
        foreach ($v['items'] as $item) {
            ensure(is_array($item),'Sujet invalide');
            ensure(is_array($item['references']??[]),'Références invalides');
            foreach (['category','priority','title','finding','question','source'] as $key) plain($item[$key]??'',30000,false);
            foreach ($item['references']??[] as $r) {
                plain($r['label']??'',500,false);
                ensure(in_array($r['file']??null,$v['sources'],true) && (!isset($r['page']) || (is_int($r['page']) && $r['page']>0)),'Référence PDF non résolue');
            }
        }
        foreach (Fields::initial($v) as $key=>$value) Fields::valid($key,$value);
        ensure(is_array($v['budgets']??null) && array_is_list($v['budgets']) && count($v['budgets'])===4,'Quatre positions budgétaires requises');
        plain($v['summary']??'',60000,false);
        ensure(is_array($v['charts']??[]) && is_array($v['budgetRows']??[]),'Tableaux du dossier initial invalides');
        foreach ($v['charts']??[] as $key=>$series) {
            ensure(is_array($series) && is_string($key) && array_is_list($series),'Graphique invalide');
            foreach ($series as $pair) {
                ensure(is_array($pair) && array_is_list($pair) && count($pair)<=3 && (is_bool($pair[2]??false) || in_array($pair[2],[0,1],true)),'Série invalide');
                plain($pair[0]??null,500);
                Finance::cents($pair[1]??null);
            }
        }
        foreach ($v['budgets'] as $amount) {
            ensure(is_int($amount)||is_float($amount)||$amount===null,'Indicateur non numérique');
            if ($amount!==null) Finance::cents($amount);
        }
        foreach ($v['budgetRows']??[] as $line) {
            ensure(is_array($line) && array_is_list($line) && count($line)===4,'Ligne budgétaire invalide');
            plain($line[0]??null,500);
            foreach (array_slice($line,1) as $amount) {
                ensure($amount===null || is_scalar($amount),'Cellule invalide');
                if (is_numeric($amount)) Finance::cents($amount);
            }
        }
    }
    public static function run(Store $s, bool $dry): array {
        if ($s->isMaria()) {
            if (!$dry) $s->schema();
            MariaSnapshot::check($s);
        } else ensure($s->db->query('PRAGMA integrity_check')->fetchColumn()==='ok','Intégrité SQLite en défaut');
        $report=[];
        try {
            $s->tx(function() use ($s,$dry,&$report) {
                if (!$s->isMaria()) $s->schema();
                $base=$s->root.'/exercises';
                if (is_dir($base)) {
                    $base=Vault::child($s->root,'exercises',true);
                    foreach (scandir($base) as $year) {
                        if (!preg_match('/^\d{4}-\d{4}$/D',$year)) continue;
                        $dir=Vault::child($base,$year,true);
                        if (!is_file($dir.'/analyse.json')) continue;
                        $file=Vault::child($dir,'analyse.json');
                        ensure(filesize($file)<=8388608,'JSON trop volumineux',413);
                        $raw=file_get_contents($file);
                        $v=decode($raw);
                        ensure(is_array($v),'JSON initial invalide');
                        self::validate($v);
                        $old=$s->one('SELECT * FROM exercises WHERE id=?',[$year]);
                        $hash=hash('sha256',$raw);
                        ensure(!$old || $old['fingerprint']===$hash,'Dossier modifié depuis la migration',409);
                        $docs=[];
                        foreach ($v['sources'] as $label=>$filename) {
                            ensure(is_string($filename) && strtolower(pathinfo($filename,PATHINFO_EXTENSION))==='pdf','Nom de pièce PDF requis');
                            $path=Vault::child(Vault::child($dir,'documents',true),plain($filename,255));
                            $docs[$filename]=[(string)$label,$path,Vault::inspect($path)];
                        }
                        if (!$old) {
                            $s->run('INSERT INTO exercises(id,title,initial,fingerprint) VALUES(?,?,?,?)',[$year,plain($v['title']??$year,500),$raw,$hash]);
                            foreach ($docs as $filename=>[$label,$path,$sha]) {
                                $id=identifier();
                                $key=Vault::put($s,$year,$id,$path,$dry);
                                $data=['title'=>$label,'filename'=>$filename,'category'=>'Dossier initial','file'=>$key,'share'=>false,'version'=>1];
                                $s->run("INSERT INTO records(exercise,kind,id,data,rev,author,changed,deleted) VALUES(?,'document',?,?,1,0,?,0)",[$year,$id,encode($data),now()]);
                            }
                            $s->audit($year,null,'migration','dossier initial',1);
                        } else {
                            foreach ($docs as [,,$sha]) ensure((bool)$s->one('SELECT 1 FROM files WHERE exercise=? AND sha256=?',[$year,$sha]),'Source PDF modifiée',409);
                        }
                        $fields=Fields::read($s,$year,$v);
                        $rows=$s->all('SELECT * FROM fields WHERE exercise=?',[$year]);
                        foreach ($rows as $r) {
                            $val=decode($r['value']);
                            ensure(isset($fields[$r['field']]) && $fields[$r['field']]['value']===$val && $fields[$r['field']]['rev']===$r['rev'],'Surcharge inconnue ou incohérente');
                            Fields::valid($r['field'],$val);
                        }
                        $report[$year]=['result'=>$old?'inchangé':'brouillon','sha256'=>$hash,'questions'=>count($v['items']),
                            'fields'=>count($rows),'history'=>$s->one('SELECT count(*) n FROM history WHERE exercise=?',[$year])['n'],
                            'pdf'=>array_values(array_column($docs,2))];
                    }
                }
                foreach (['fields','history'] as $table) ensure(!$s->one("SELECT 1 FROM $table WHERE exercise NOT IN (SELECT id FROM exercises)"),'Exercice absent du dossier initial');
                if ($dry) throw new Simulation();
            });
        } catch (Simulation) {}
        return $report;
    }
}
final class Simulation extends \RuntimeException {}
