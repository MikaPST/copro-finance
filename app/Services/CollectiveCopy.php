<?php
declare(strict_types=1);
namespace CoproFinance;

/** Une page citée est toujours la page physique du PDF auquel le lien donne accès. */
final class CollectiveCopy {
    public static function checkDecision(array $data,int $page,int $result): void {
        $pages=$data['originalPages']??null;
        if ($pages===null) return;
        ensure(isset($pages[$page-1],$pages[$result-1]) &&
            $pages[$result-1]-$pages[$page-1]===$result-$page,
            'Les pages de la résolution et de son résultat ne se suivent pas dans le PDF d’origine.');
    }

    public static function validate(mixed $input,int $count,?string $pdf): array {
        ensure(is_array($input) && $pdf && ($input['reviewed']??false)===true,
            'Vérifiez les pages de la copie collective avant de continuer.');
        $pages=$input['kept']??null;
        $length=$input['count']??null;
        ensure(is_int($length) && $length>=1 && $length<=100000 && is_array($pages) &&
            array_is_list($pages) && count($pages)===$count && $count<=200,'Pagination de la copie incorrecte.');
        $previous=0;
        foreach ($pages as $page) {
            ensure(is_int($page) && $page>$previous && $page<=$length,'Correspondance des pages invalide.');
            $previous=$page;
        }
        // Contrôle de cohérence du format émis par collective-pdf.js, jamais une
        // certification du contenu visuel, qui doit être relu par le Conseil.
        $start=file_get_contents($pdf,false,null,0,180);
        ensure(str_starts_with($start,"%PDF-1.4\n%\xe2\xe3\xcf\xd3\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Count ".$count." /Kids ["),
            'La copie fournie ne correspond pas au nombre de pages relues.');
        return ['originalPages'=>$pages,'originalCount'=>$length];
    }

    // Appelé dans la transaction de documentApply. Ne jamais associer une page
    // supprimée à sa voisine, ni modifier une ancienne publication.
    public static function replace(Portal $portal,string $year,array $view,array $p,string $pdf,array $copy,string $batch): array {
        $s=$portal->s;
        $src=$p['replace'];
        ensure(is_array($src) && ($src['confirmed']??null)===true && $view['exercise']['state']==='Brouillon',
            'Confirmez le remplacement dans le brouillon.');
        $id=plain($src['id']??null,64);
        $old=array_column($view['records']['document']??[],null,'id')[$id]??null;
        $source=$old['data']['file']??null;
        ensure($old && $old['rev']===($src['rev']??null) && $source===($src['file']??null) &&
            DocumentLibrary::isRestricted($s,$year,$source),'La version a changé ou sa diffusion reste autorisée.',409);
        $dbFile=$s->one('SELECT id,sha256 FROM files WHERE exercise=? AND document=? AND id=?',[$year,$id,$source]);
        ensure($dbFile && is_string($src['hash']??null) && hash_equals($dbFile['sha256'],$src['hash']),'Rouvrez la version à corriger.',409);
        Vault::verified($s,$dbFile);
        $map=[];
        foreach ($copy['originalPages'] as $index=>$page) $map[$page]=$index+1;
        $data=$old['data'];
        if (isset($data['originalPages'])) {
            ensure(count($data['originalPages'])===$copy['originalCount'],'Pagination précédente incohérente.',409);
            foreach ($copy['originalPages'] as &$page) $page=$data['originalPages'][$page-1];
            unset($page);
            $copy['originalCount']=$data['originalCount'];
        }
        $data['title']=plain($p['title']??null,500);
        $data['source']='Copie collective';
        $data['share']=false;
        Records::save($portal,$year,['kind'=>'document','id'=>$id,'rev'=>$old['rev'],'data'=>$data],$pdf,$batch,copy:$copy);
        $file=$s->one('SELECT id FROM files WHERE exercise=? AND document=? AND sha256=?',[$year,$id,$p['hash']])['id'];
        $remap=static function(int $page) use ($map): int {
            ensure(isset($map[$page]),"La page $page est citée. Conservez-la ou corrigez son rattachement avant de remplacer le PDF.",409);
            return $map[$page];
        };
        $update=static function(array &$entry) use ($id,$source,$file,$remap): bool {
            $changed=false;
            if (($entry['document']??null)===$id && isset($entry['page'])) {
                $entry['page']=$remap($entry['page']);
                $changed=true;
            }
            foreach ($entry['references']??[] as $i=>$ref) {
                if (($ref['document']??null)!==$id || ($ref['file']??$source)!==$source) continue;
                $entry['references'][$i]['file']=$file;
                if (isset($ref['page'])) $entry['references'][$i]['page']=$remap($ref['page']);
                $changed=true;
            }
            return $changed;
        };
        $initial=$view['initial'];
        foreach (['evidence','items'] as $section) {
            foreach (array_keys($initial[$section]??[]) as $i) $update($initial[$section][$i]);
        }
        if ($initial!==$view['initial'])
            $s->run('UPDATE exercises SET initial=? WHERE id=?',[encode($initial),$year]);
        foreach ($view['records'] as $kind=>$rows) {
            if ($kind==='document') continue;
            foreach ($rows as $row) {
                $next=$row['data'];
                if (!$update($next)) continue;
                // Les comptes rendus générés par l'import contiennent aussi le
                // numéro dans le texte des décisions, utilisé pour retrouver le PV.
                if ($kind==='meeting' && isset($next['minutes']) &&
                    count(array_unique(array_column($next['references']??[],'file')))===1) {
                    $next['minutes']=preg_replace_callback('/^(?:Budget \d{4}-\d{4} · |Approbation \d{4}-\d{4} · |Installation de caméras · ).*$/mu',
                        fn($line)=>preg_replace_callback('/\bp\. (\d+)\b/',fn($m)=>'p. '.$remap((int)$m[1]),$line[0]),$next['minutes']);
                }
                $rev=$row['rev']+1;
                $s->run('UPDATE records SET data=?,rev=?,author=?,changed=? WHERE exercise=? AND kind=? AND id=?',
                    [encode($next),$rev,$portal->user->id,now(),$year,$kind,$row['id']]);
                $s->change($year,$portal->user,$kind.':'.$row['id'],$row['data'],$next,$rev,$batch);
            }
        }
        // Une correction de référence peut réordonner les fiches par date de modification.
        // Les montants, les ventilations et les preuves actives doivent rester identiques.
        $check=static function(array $v): array {
            $totals=Finance::totals($v);
            $totals['evidence']=array_keys($totals['evidence']);
            foreach (['categories','suppliers','projects'] as $name) ksort($totals[$name]);
            usort($totals['byCategory'],fn($a,$b)=>strcmp($a['category'],$b['category']));
            return $totals;
        };
        ensure($check($view)===$check($portal->view($year)),'Les montants ou les preuves seraient modifiés. Le remplacement a été annulé.',409);
        $s->audit($year,$portal->user,'remplacement par une copie collective','document:'.$id);
        return ['document'=>$id,'count'=>0,'linked'=>false,'kind'=>'document','ids'=>[],'rev'=>$s->year($year)['rev']];
    }
}
