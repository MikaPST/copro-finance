<?php
declare(strict_types=1);
namespace CoproFinance;

/** La corbeille conserve les versions du PDF et ne modifie aucune écriture. */
final class DocumentLibrary {
    public static function state(Portal $portal,array $view): array {
        $portal->user->editor();
        $year=$view['exercise']['id'];
        $trash=$portal->s->all("SELECT id,rev,changed,json_extract(data,'$.title') title,
            json_extract(data,'$.category') category,json_extract(data,'$.version') version
            FROM records WHERE exercise=? AND kind='document' AND deleted=1 ORDER BY changed DESC,rowid DESC",[$year]);
        return ['trash'=>$trash,'protected'=>self::protections($portal->s,$view),
            'restricted'=>(object)self::restricted($portal->s,$year)];
    }

    /** Les alertes suivent chaque fichier, y compris les anciennes versions et les PDF dans la corbeille.
     *  Elles ne dépendent ni de la durée du journal d'audit ni de la révision restaurée. */
    public static function restricted(Store $s,string $year): array {
        $rows=$s->all("SELECT a.value AS file FROM records r, json_each(r.data,'$.restrictedFiles') a
            WHERE r.exercise=? AND r.kind='document' ORDER BY a.value",[$year]);
        return array_fill_keys(array_column($rows,'file'),true);
    }

    public static function isRestricted(Store $s,string $year,string $file): bool {
        return (bool)$s->one("SELECT 1 FROM files f JOIN records r ON r.exercise=f.exercise AND r.id=f.document
            WHERE f.id=? AND f.exercise=? AND r.kind='document'
            AND EXISTS (SELECT 1 FROM json_each(r.data,'$.restrictedFiles') WHERE value=f.id)",[$file,$year]);
    }

    public static function restrict(Portal $portal,string $year,array $p): array {
        $portal->user->editor();
        $s=$portal->s;
        $ex=$s->year($year);
        ensure($ex['state']!=='Archivé','Exercice archivé',403);
        ensure(($p['confirm']??null)===true,'Confirmez le retrait des accès à cette version.',400);
        ensure(($p['destination']??null)===$year && ($p['exerciseRev']??null)===$ex['rev'],
            'L’exercice a changé. Actualisez la bibliothèque avant de continuer.',409);
        $id=plain($p['id']??null,64);
        $file=plain($p['file']??null,64);
        $row=$s->one("SELECT r.data,r.rev FROM records r JOIN files f ON f.exercise=r.exercise AND f.document=r.id
            WHERE r.exercise=? AND r.kind='document' AND r.id=? AND r.deleted=0 AND f.id=?",[$year,$id,$file]);
        ensure($row!==null,'Version introuvable dans cet exercice.',404);
        ensure($row['rev']===($p['rev']??null),'Ce document a changé. Actualisez la bibliothèque.',409);
        $old=$data=decode($row['data']);
        ensure(!in_array($file,$data['restrictedFiles']??[],true),'Cette version est déjà réservée au Conseil.',409);
        $data['restrictedFiles'][]=$file;
        if ($data['file']===$file) $data['share']=false;
        $rev=$row['rev']+1;
        $s->run("UPDATE records SET data=?,rev=?,author=?,changed=? WHERE exercise=? AND kind='document' AND id=?",
            [encode($data),$rev,$portal->user->id,now(),$year,$id]);
        // Le retrait immédiat d’un PDF s’applique aussi à l’instantané, sans demander
        // au membre du conseil le droit de rouvrir le reste de l’exercice.
        $s->change($year,$portal->user,'document:'.$id,$old,$data,$rev,
            keepPublished:$ex['state']==='Publié' && !$portal->user->admin);
        $s->audit($year,$portal->user,'retrait des accès au PDF','fichier:'.$file,$rev);
        return compact('id','file','rev')+['exerciseRev'=>$ex['rev']+1];
    }

    private static function protections(Store $s,array $view): array {
        $year=$view['exercise']['id'];
        $locks=$files=[];
        if (empty($view['records']['document'])) return [];
        foreach ($s->all('SELECT id,document FROM files WHERE exercise=?',[$year]) as $file) {
            $files[$file['id']]=$file['document'];
        }
        foreach ($view['records']['document'] as $row) {
            if (isset($row['data']['filename'])) $files[$row['data']['filename']]=$row['id'];
        }
        $protect=static function(array $entry,string $reason) use (&$locks,$files): void {
            if (!empty($entry['document'])) $locks[$entry['document']]=$reason;
            foreach ($entry['references']??[] as $ref) {
                if (!empty($ref['document'])) $locks[$ref['document']]=$reason;
                if (isset($files[$ref['file']??''])) $locks[$files[$ref['file']]]=$reason;
            }
        };
        foreach ($view['records'] as $kind=>$rows) {
            $reason=match($kind) {
                'budget'=>'Ce PDF justifie une ligne du budget.',
                'expense'=>'Ce PDF justifie une dépense.',
                'meeting'=>'Ce PDF est lié à une réunion.',
                default=>'Ce PDF est lié à une fiche de l’exercice.'
            };
            foreach ($rows as $row) $protect($row['data'],$reason);
        }
        foreach ($view['initial']['items']??[] as $item) $protect($item,'Ce PDF est cité dans une question.');
        foreach ($view['initial']['evidence']??[] as $entry) $protect($entry,'Ce PDF justifie un indicateur.');
        foreach ($view['initial']['sources']??[] as $name) {
            if (is_string($name) && isset($files[$name])) $locks[$files[$name]]='Ce PDF est une source du dossier initial.';
        }
        foreach ($s->all("SELECT DISTINCT f.document FROM files f WHERE f.exercise=? AND
            (EXISTS (SELECT 1 FROM syndic_documents d WHERE d.file=f.id)
            OR EXISTS (SELECT 1 FROM syndic_uploads u WHERE u.file=f.id))",[$year]) as $row) {
            $locks[$row['document']]='Ce PDF est associé à un échange avec le syndic.';
        }
        $published=$s->isMaria()?
            "SELECT DISTINCT d.id FROM publications p,
                JSON_TABLE(p.body,'$.records.document[*]' COLUMNS (id VARCHAR(128) PATH '$.id')) d WHERE p.exercise=?":
            "SELECT DISTINCT json_extract(d.value,'$.id') id FROM publications p,
                json_each(p.body,'$.records.document') d WHERE p.exercise=?";
        foreach ($s->all($published,[$year]) as $row) {
            $locks[$row['id']]='Une version de ce PDF figure dans une publication.';
        }
        return $locks;
    }

    public static function move(Portal $portal,string $year,array $p,bool $restore): array {
        $portal->user->editor();
        $s=$portal->s;
        $ex=$s->year($year);
        ensure($ex['state']!=='Archivé','Exercice archivé',403);
        ensure(($p['confirm']??null)===true,'Confirmez votre choix.',400);
        ensure(($p['destination']??null)===$year && ($p['exerciseRev']??null)===$ex['rev'],
            'L’exercice a changé. Actualisez la bibliothèque avant de continuer.',409);
        $id=plain($p['id']??null,64);
        $row=$s->one("SELECT data,rev,deleted FROM records WHERE exercise=? AND kind='document' AND id=?",[$year,$id]);
        ensure($row!==null,'Document introuvable',404);
        ensure((bool)$row['deleted']===$restore && $row['rev']===($p['rev']??null),
            'Le document a changé. Actualisez la bibliothèque.',409);
        $data=decode($row['data']);
        if ($restore) {
            $file=$s->one('SELECT id,sha256 FROM files WHERE exercise=? AND document=? AND id=?',[$year,$id,$data['file']]);
            ensure($file!==null,'Fichier indisponible',409);
            Vault::verified($s,$file);
            $data['share']=false;
        } else {
            // Recalcul sous le verrou d’écriture, y compris les liens ajoutés par le syndic.
            $locks=self::protections($s,$portal->view($year));
            if (isset($locks[$id])) throw new Problem(409,'Suppression impossible. '.$locks[$id]);
        }
        $rev=$row['rev']+1;
        $s->run("UPDATE records SET deleted=?,data=?,rev=?,author=?,changed=? WHERE exercise=? AND kind='document' AND id=?",
            [(int)!$restore,encode($data),$rev,$portal->user->id,now(),$year,$id]);
        $s->change($year,$portal->user,'document:'.$id,$restore?null:$data,$restore?$data:null,$rev);
        $s->audit($year,$portal->user,$restore?'restauration du document':'mise à la corbeille','document:'.$id,$rev);
        return compact('id','rev');
    }
}
