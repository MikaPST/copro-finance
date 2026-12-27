<?php
declare(strict_types=1);
namespace CoproFinance;

/** Reprise de cartes privées. L’export brut, ses utilisateurs et ses commentaires restent côté client. */
final class McpActionImport {
    public const ADD='importer_actions';
    private const LIMIT=25;

    public static function schema(): array {
        $fields=Records::schema()['action'];
        return ['type'=>'array','minItems'=>1,'maxItems'=>self::LIMIT,'items'=>[
            'type'=>'object','additionalProperties'=>false,'required'=>['titre','statut'],
            'properties'=>[
                'titre'=>['type'=>'string','minLength'=>1,'maxLength'=>500],
                'statut'=>['type'=>'string','enum'=>$fields['status'][1]],
                'priorite'=>['type'=>'string','enum'=>$fields['priority'][1]],
                'description'=>['type'=>'string','maxLength'=>2000],
                'echeance'=>['type'=>'string','format'=>'date'],
                'etiquettes'=>['type'=>'array','maxItems'=>12,'items'=>[
                    'type'=>'string','minLength'=>1,'maxLength'=>40,'pattern'=>'^[^,;\r\n]+$']],
            ],
        ]];
    }

    public static function prepare(Store $s,string $year,array $args): array {
        $rows=$args['actions']??null;
        ensure(!array_diff(array_keys($args),['exercice','requete','actions']) && is_array($rows)
            && array_is_list($rows) && $rows && count($rows)<=self::LIMIT,'Indiquez de 1 à 25 actions.');
        $lines=[];
        foreach ($rows as $item) {
            ensure($item instanceof \stdClass || is_array($item),'Action incorrecte.');
            $row=(array)$item;
            ensure(!array_diff(array_keys($row),['titre','statut','priorite','description','echeance','etiquettes']),
                'Champ d’action non pris en charge.');
            $data=['title'=>trim(plain($row['titre']??null,500)),'status'=>plain($row['statut']??null,32),
                'priority'=>array_key_exists('priorite',$row)?plain($row['priorite'],32):'Normale'];
            if (array_key_exists('description',$row)) $data['description']=plain($row['description'],8000,false);
            if (array_key_exists('echeance',$row)) $data['due']=dateISO($row['echeance']);
            if (array_key_exists('etiquettes',$row)) {
                $labels=$row['etiquettes'];
                ensure(is_array($labels) && array_is_list($labels) && count($labels)<=12,'Indiquez au maximum 12 étiquettes.');
                foreach ($labels as $label) {
                    $value=plain($label,160);
                    ensure(mb_strlen($value)<=40 && !preg_match('/[,;\r\n]/u',$value) && preg_match('/\S/u',$value),
                        'Étiquette invalide. Indiquez un seul libellé de 40 caractères maximum.');
                }
                $data['labels']=implode("\n",$labels);
            }
            $lines[]=Records::validate($s,$year,'action',$data,true);
        }
        return ['lines'=>$lines];
    }
}
