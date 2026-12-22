<?php
$appearance=\CoproFinance\Branding::current();
$brandEscape=static fn(string $text): string=>htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$appName=$brandEscape($appearance['name']);
$residence=$brandEscape($appearance['residence']);
$appLogo=$brandEscape($appearance['logo']?:'/assets/brand/copro.png');
$wordmark=str_ends_with($appName,' Finance')
    ? substr($appName,0,-8).' <span>Finance</span>' : $appName;
$brandAttrs='data-brand="'.$brandEscape($appearance['theme']).'" data-app-name="'.$appName.'" data-residence="'.$residence.'" data-file-prefix="'.$brandEscape(\CoproFinance\Branding::filename()).'"';
if ($appearance['name']!==\CoproFinance\Branding::DEFAULTS['name'] || $appearance['residence']!==\CoproFinance\Branding::DEFAULTS['residence']) $brandAttrs.=' data-custom-identity';
