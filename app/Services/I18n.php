<?php
declare(strict_types=1);
namespace CoproFinance;

/** Les clés sont des libellés de l'application. Les données métier restent dans leur langue d'origine. */
final class I18n {
    private const NAMES=['fr'=>'Français','en'=>'English','it'=>'Italiano','es'=>'Español','de'=>'Deutsch','pt'=>'Português'];
    private const INDEX=['en'=>0,'it'=>1,'es'=>2,'de'=>3,'pt'=>4];
    private static string $active='fr';
    private static array $catalogues=[];

    public static function names(): array {return self::NAMES;}
    public static function valid(mixed $code): bool {return is_string($code) && isset(self::NAMES[$code]);}
    public static function code(): string {return self::$active;}
    public static function use(string $code): void {self::$active=self::valid($code)?$code:'fr';}

    public static function cli(?string $storage=null): void {
        $choice=getenv('COPRO_FINANCE_LANG');
        self::use(self::valid($choice)?$choice:($storage!==null?Language::site($storage):'fr'));
    }

    /** Seul le premier passage dans l'assistant consulte les préférences du navigateur. */
    public static function detect(string $header): string {
        $best=0.0;
        $selected='fr';
        foreach (explode(',',strtolower(substr($header,0,4096))) as $part) {
            if (!preg_match('/^\s*([a-z]{2})(?:-[a-z0-9]{1,8})*(?:\s*;\s*q=(0(?:\.\d{0,3})?|1(?:\.0{0,3})?))?\s*$/D',$part,$m)) continue;
            $q=(float)($m[2]??1);
            if ($q>$best && self::valid($m[1])) {
                $best=$q;
                $selected=$m[1];
            }
        }
        return $selected;
    }

    private static function catalogue(string $group): array {
        if (!isset(self::$catalogues[$group])) {
            $path=dirname(__DIR__).'/Locales/'.$group.'.json';
            $data=is_file($path)?json_decode((string)@file_get_contents($path),true,8):null;
            self::$catalogues[$group]=is_array($data)?$data:[];
        }
        return self::$catalogues[$group];
    }

    public static function t(string $text,?string $code=null): string {
        $index=self::INDEX[$code??self::$active]??null;
        if ($index===null || $text==='') return $text;
        foreach (['mail','installation','settings','shared','portal','technical','documents','errors','system','mcp'] as $group) {
            $value=self::catalogue($group)[$text][$index]??null;
            if (is_string($value) && $value!=='') return $value;
        }
        return $text;
    }

    /** L’intitulé d’une colonne ou d’une rubrique peut différer du libellé de navigation. */
    public static function export(string $text): string {
        $index=self::INDEX[self::$active]??null;
        if ($index===null || $text==='') return $text;
        $value=self::catalogue('exports')[$text][$index]??null;
        return is_string($value) && $value!==''?$value:self::t($text);
    }

    public static function html(string $text): string {
        return htmlspecialchars(self::t($text),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    }

    /** Seul l'assistant change de langue sans rechargement. La vue publique a son propre lexique. */
    public static function scripts(bool $wizard=false,string $scope='login'): string {
        $groups=match ($scope) {
            'portal'=>['settings','shared','portal','installation','technical','documents'],
            'shared'=>['shared'],
            default=>['installation'],
        };
        $dict=[];
        foreach (self::INDEX as $code=>$index) {
            if (!$wizard && $code!==self::$active) continue;
            foreach ($groups as $group) {
                foreach (self::catalogue($group) as $key=>$row) {
                    if (isset($row[$index])) $dict[$code][$key]??=$row[$index];
                }
            }
        }
        $json=json_encode(['code'=>self::$active,'names'=>self::NAMES,'dict'=>(object)$dict],
            JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP);
        $nonce=defined('COPRO_FINANCE_ASSET_NONCE')?' nonce="'.COPRO_FINANCE_ASSET_NONCE.'"':'';
        return '<script id="portal-languages" type="application/json"'.$nonce.'>'.$json."</script>\n"
            .'<script src="'.WebAssets::url('i18n-runtime.js').'"></script>'."\n";
    }
}
