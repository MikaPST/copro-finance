<?php
declare(strict_types=1);
namespace CoproFinance;

/** Présentation des documents de consultation. Les clés, les centimes et les dates du dossier restent inchangés. */
final class ExportLocale {
    public static function text(string $label,array $values=[]): string {
        return strtr(I18n::export($label),$values);
    }

    public static function residence(array $brand): string {
        return $brand['rev']===0 && $brand['residence']===Branding::DEFAULTS['residence']
            ? I18n::export('Ma copropriété') : $brand['residence'];
    }

    public static function language(): string {
        return match (I18n::code()) {
            'en'=>'en-GB','de'=>'de-DE','es'=>'es-ES','it'=>'it-IT','pt'=>'pt-PT',default=>'fr-FR'
        };
    }

    public static function month(string $iso): string {
        $months=['janv.','févr.','mars','avr.','mai','juin','juil.','août','sept.','oct.','nov.','déc.'];
        return I18n::export($months[(int)substr($iso,5,2)-1]);
    }

    public static function date(string $iso): string {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])-\d{2}$/D',$iso)) return $iso;
        [$year,$month,$day]=explode('-',$iso);
        return match (I18n::code()) {
            'en'=>(int)$day.' '.self::month($iso).' '.$year,
            'de'=>"$day.$month.$year",
            default=>"$day/$month/$year",
        };
    }

    private static function decimal(float $value,bool $group): string {
        $separator=match (I18n::code()) {'en'=>',','de','it','es'=>'.',default=>' '};
        return number_format($value,2,I18n::code()==='en'?'.':',',$group?$separator:'');
    }

    /** Valeur non groupée pour l’interopérabilité des tableurs. */
    public static function cell(int $cents): string {
        return self::decimal($cents/100,false);
    }

    public static function money(?int $cents,bool $signed=false,string $unit='€'): string {
        if ($cents===null) return '-';
        $sign=$cents<0?'-':($signed && $cents>0?'+':'');
        $amount=self::decimal(abs($cents)/100,true);
        return $sign.(I18n::code()==='en'?$unit.($unit==='€'?'':' ').$amount:$amount.' '.$unit);
    }

    public static function rate(?float $value,bool $signed=false): string {
        if ($value===null) return '-';
        return ($signed && $value>0?'+':'').self::decimal($value,true).(in_array(I18n::code(),['en','it','pt'],true)?'%':' %');
    }

    /** Seuls les fragments générés par Finance::totals et Publication::snapshot sont traduits. */
    public static function origin(string $origin): string {
        if (I18n::code()==='fr') return $origin;
        $parts=[
            'Synthèse collective à la date de publication. Les charges courantes excluent les travaux et les provisions.',
            'Réalisé issu de la synthèse initiale si disponible',
            'Réalisé calculé sur les seules écritures visibles, hors provisions et travaux',
            'Versions recalculées sur les lignes visibles uniquement :',
            'initiale','révisée','proposée','votée',
            'Le budget initial a été voté en assemblée. Les deux colonnes reprennent les mêmes montants.',
            'Le dernier vote adopte le budget révisé. Le montant initial reste visible pour calculer la révision.',
            'Le premier vote fixe le budget initial de cet exercice.',
            'Le premier vote justifie uniquement le total du budget initial.',
            'Le procès-verbal confirme l’adoption du projet sans modification.',
            'La proposition a été adoptée sans changement de montant.',
        ];
        return strtr($origin,array_combine($parts,array_map(I18n::export(...),$parts)));
    }
}
