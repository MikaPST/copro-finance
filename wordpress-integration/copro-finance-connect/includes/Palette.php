<?php
declare(strict_types=1);
namespace CoproFinance\Connect;

/** Identité commune au portail et aux messages envoyés par Connect. */
final class Palette {
    public const THEMES=[
        'foret'=>['#103F36','#146656','#DFB584'],'ocean'=>['#123951','#135C79','#87D6E4'],
        'lavande'=>['#3F315F','#685094','#CCB2F3'],'terracotta'=>['#5B302A','#914934','#F4B586'],
        'ardoise'=>['#233342','#40576E','#B6CBD9']
    ];

    public static function colors(string $theme): array {
        return array_combine(['primary','secondary','accent'],self::THEMES[$theme]);
    }

    public static function wordmark(string $name,?string $theme=null): string {
        $escaped=htmlspecialchars($name,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        if (!str_ends_with($escaped,' Finance')) return $escaped;
        $style=$theme===null?'':' style="color:'.self::colors($theme)['accent'].'"';
        return substr($escaped,0,-8).' <span'.$style.'>Finance</span>';
    }
}
