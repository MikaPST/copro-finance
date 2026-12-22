<?php
namespace CoproFinance;
$part=Dashboard::forYear($a,$year);
ok(!preg_match('/SECRET|:notes|:answer|generalNotes|documentChecks|comment|meeting|author/',encode($part)),'tableau de bord limité aux données utiles');
ok(count($part['records']['action'])===1 && $part['totals']['budgets'][1]===1020,'activité et calculs de la vue Conseil');
$part=Dashboard::forYear($r,$year);
ok(!isset($part['records']['action']) && !isset($part['records']['contract']) && !str_contains(encode($part),'SECRET'),'tableau de bord sans activité interne en lecture');
ok($part['totals']['budgets'][1]===1020 && $part['totals']['collective']['entries']===2 &&
    !isset($part['records']['expense']) && !$part['totals']['suppliers'],
    'réalisé publié avec avoir, sans provision ni détail des factures');
ok($part['exercise']['rev']<$a->view($year)['exercise']['rev'],'les modifications du brouillon restent internes');
rejects(404,fn()=>Dashboard::forYear($r,'2041-2042'),'sélecteur sans accès au brouillon');
rejects(404,fn()=>Dashboard::forYear($r,'../individuel'),'aucun chemin accepté comme exercice');
