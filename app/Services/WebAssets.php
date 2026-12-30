<?php
declare(strict_types=1);
namespace CoproFinance;

/** Une adresse stable par livraison, y compris pour les imports relatifs des modules. */
final class WebAssets {
    private static function suffix(): string {
        static $suffix;
        // La version en clair reste réservée à l'administration.
        return $suffix??='?v='.substr(hash('sha256','copro-finance-assets:'.Updates::current()),0,16);
    }

    public static function url(string $file): string {
        return '/assets/'.$file.self::suffix();
    }

    public static function favicon(): string {
        $href=Branding::favicon()??self::url('brand/copro.png');
        return '<link rel="icon" type="image/png" href="'.htmlspecialchars($href,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'">'."\n";
    }

    public static function styles(string ...$names): string {
        $tags=[];
        foreach ($names as $name) {
            $tags[]='<link rel="stylesheet" href="'.self::url($name.'.css').'">';
        }
        return implode("\n",$tags)."\n";
    }

    public static function module(string $entry): string {
        // Le suffixe du point d'entrée seul n'est pas transmis par import './module.js'.
        // Limiter les pages sans session aux dépendances de leur propre point d'entrée.
        $files=match ($entry) {
            'install'=>['preferences.js','i18n.js'],
            'task-public'=>['task-colors.js','task-card.js','i18n.js'],
            'app','syndic'=>array_map('basename',glob(dirname(__DIR__,2).'/public/assets/*.js')?:[]),
        };
        $imports=[];
        foreach ($files as $file) {
            if (preg_match('/\A[a-z0-9][a-z0-9-]*\.js\z/D',$file)) $imports['/assets/'.$file]=self::url($file);
        }
        if ($entry==='app') {
            foreach (['recognition/pdf.js','recognition/tesseract.esm.min.js'] as $file) {
                $imports['/assets/'.$file]=self::url($file);
            }
        }
        $map=json_encode(['imports'=>(object)$imports],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG);
        $nonce=defined('COPRO_FINANCE_ASSET_NONCE')?' nonce="'.COPRO_FINANCE_ASSET_NONCE.'"':'';
        return '<script type="importmap"'.$nonce.'>'.$map."</script>\n"
            .'<script type="module" src="'.self::url($entry.'.js').'"></script>'."\n";
    }
}
