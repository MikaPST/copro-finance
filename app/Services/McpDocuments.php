<?php
declare(strict_types=1);
namespace CoproFinance;

/** Un droit vise une version physique de la bibliothèque, jamais une URL ou un chemin fourni par le client. */
final class McpDocuments {
    public static function available(Store $s,?array $selected=null,bool $withPages=false): array {
        if ($selected===[]) return [];
        $files=$selected===null?[]:array_column($selected,null,'file');
        $filter=$files?' AND f.id IN ('.implode(',',array_fill(0,count($files),'?')).')':'';
        $pagination=$withPages?",json_extract(r.data,'$.originalPages') AS originalPages":'';
        $rows=$s->all("SELECT r.exercise,r.id,f.id AS file,json_extract(r.data,'$.title') AS title,
            json_extract(data,'$.version') AS version $pagination FROM records r JOIN exercises e ON e.id=r.exercise
            JOIN files f ON f.exercise=r.exercise AND f.document=r.id AND f.id=json_extract(r.data,'$.file')
            WHERE e.state<>'Archivé' AND r.kind='document' AND r.deleted=0
            AND NOT EXISTS (SELECT 1 FROM json_each(r.data,'$.restrictedFiles') WHERE value=f.id)
            $filter ORDER BY r.exercise DESC,title,r.id",array_keys($files));
        $out=[];
        foreach ($rows as $row) {
            if ($selected!==null && self::reference($row)!==$files[$row['file']]) continue;
            $row['version']=(int)($row['version']??1);
            if ($withPages) {
                // La page citée appartient à la copie autorisée. La pagination de l’original reste interne.
                $row['pages']=$row['originalPages']===null?10000:count(decode($row['originalPages']));
                unset($row['originalPages']);
            }
            $out[]=$row;
        }
        return $out;
    }

    private static function reference(array $row): array {
        return ['exercise'=>$row['exercise'],'id'=>$row['id'],'file'=>$row['file']];
    }

    public static function selection(Store $s,array $years,mixed $docs): array {
        ensure(is_array($docs) && array_is_list($docs) && count($docs)<=25,'Choisissez jusqu’à 25 PDF.');
        $selected=[];
        foreach ($docs as $doc) {
            ensure(is_array($doc) && count($doc)===3 && in_array($doc['exercise']??null,$years,true)
                && is_string($doc['id']??null) && is_string($doc['file']??null)
                && !isset($selected[$doc['file']]),'Sélection de PDF invalide.');
            $selected[$doc['file']]=self::reference($doc);
        }
        ensure(count(self::available($s,$selected))===count($selected),'Un PDF est indisponible ou sa version a changé.',409);
        return array_values($selected);
    }

    public static function code(array $ctx,array $row): string {
        return hash('sha256',encode([$ctx['grant'],$row['exercise'],$row['id'],$row['file']]));
    }

    /** Résout la pièce sans accepter un chemin, un identifiant interne ou une version de remplacement. */
    public static function source(Store $s,array $ctx,string $year,mixed $code): array {
        ensure(is_string($code),'Document attendu.');
        foreach (self::available($s,$ctx['documents'],withPages:true) as $row) {
            if ($row['exercise']!==$year || !hash_equals(self::code($ctx,$row),$code)) continue;
            $file=$s->one('SELECT * FROM files WHERE exercise=? AND document=? AND id=?',[$year,$row['id'],$row['file']]);
            ensure($file && $file['size']<=Vault::MAX,'PDF indisponible.',403);
            Vault::verified($s,$file);
            return self::reference($row)+['pages'=>$row['pages']];
        }
        throw new Problem(403,'PDF indisponible pour cet accès.');
    }

    public static function recheck(Store $s,array $ctx,string $year,array $lines): void {
        $sources=[];
        foreach ($lines as $line) {
            if (!isset($line['document'])) continue;
            $ref=$line['references'][0];
            $code=self::code($ctx,['exercise'=>$year,'id'=>$line['document'],'file'=>$ref['file']]);
            $sources[$code]??=self::source($s,$ctx,$year,$code);
            self::link($sources[$code],$ref['page']);
        }
    }

    public static function link(array $source,mixed $page): array {
        ensure(is_int($page) && $page>0 && $page<=$source['pages'],'Page PDF invalide.');
        $document=$source['id'];
        $file=$source['file'];
        return ['document'=>$document,'references'=>[compact('document','page','file')]];
    }

    public static function call(Store $s,array $ctx,string $tool,array $args): array {
        ensure((bool)$ctx['documents'],'Aucun PDF autorisé.',403);
        $year=$args['exercice']??null;
        $read=$tool==='lire_pdf';
        ensure(($read || $tool==='lister_pdf') && count($args)===($read?2:1) && is_string($year)
            && (!$read || is_string($args['document']??null)),'Paramètres du PDF invalides.');
        ensure(in_array($year,array_column($ctx['scope'],'id'),true),'Exercice indisponible.',403);
        $list=[];
        foreach (self::available($s,$ctx['documents']) as $row) {
            if ($row['exercise']!==$year) continue;
            $code=self::code($ctx,$row);
            $entry=['document'=>$code,'titre'=>$row['title'],'version'=>$row['version']];
            if (!$read) {
                $list[]=$entry;
                continue;
            }
            if (!hash_equals($code,$args['document'])) continue;
            $file=$s->one('SELECT * FROM files WHERE exercise=? AND document=? AND id=?',[$year,$row['id'],$row['file']]);
            ensure($file && $file['size']<=Vault::MAX,'PDF indisponible.',403);
            $bytes=file_get_contents(Vault::verified($s,$file),false,null,0,Vault::MAX+1);
            ensure(is_string($bytes) && strlen($bytes)===$file['size'] && str_starts_with($bytes,'%PDF-')
                && hash_equals($file['sha256'],hash('sha256',$bytes)),'PDF indisponible.',403);
            $s->audit($year,$ctx['user'],'lecture PDF MCP',$row['id'].' · v'.$row['version']);
            // Le binaire n'est pas dupliqué dans le résumé textuel.
            return [['exercice'=>$year]+$entry,['type'=>'resource','resource'=>[
                'uri'=>'copro-finance://pdf/'.$code,'mimeType'=>'application/pdf','blob'=>base64_encode($bytes)]]];
        }
        ensure(!$read,'PDF indisponible pour cet accès.',403);
        return [['exercice'=>$year,'documents'=>$list],null];
    }
}
