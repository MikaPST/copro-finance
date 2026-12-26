<?php
declare(strict_types=1);
namespace CoproFinance;
use RuntimeException;

umask(0077);
foreach (glob(__DIR__.'/*/*.php') as $source) {
    if (basename(dirname($source))!=='Views') require_once $source;
}

final class Problem extends RuntimeException {
    public function __construct(int $status, string $message, public array $details = []) {
        parent::__construct($message, $status);
    }
}
function ensure(bool $ok, string $message = 'Données invalides', int $code = 422, array $details = []): void {
    if (!$ok) throw new Problem($code, $message, $details);
}
function encode(mixed $v): string {
    return json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
function decode(string $v): mixed {
    try {return json_decode($v,true,64,JSON_THROW_ON_ERROR);}
    catch (\JsonException) {throw new Problem(422, 'JSON invalide');}
}
function now(): string {return gmdate('c');}
/** Garder la ressource pendant toute la maintenance, y compris les opérations CLI sur les pièces. */
function maintenanceLock(string $root) {
    $path=$root.'/.maintenance.lock';
    ensure(!is_link($path),'Verrou de maintenance inaccessible.',503);
    $lock=fopen($path,'c');
    ensure($lock && flock($lock,LOCK_EX|LOCK_NB),'Maintenance déjà en cours.',409);
    return $lock;
}
function identifier(): string {return bin2hex(random_bytes(16));}
function plain(mixed $s, int $max = 240, bool $required = true): string {
    ensure(is_string($s) && (!$required || trim($s) !== '') && strlen($s) <= $max
        && preg_match('//u',$s) && !preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/',$s), "Texte non valide ou trop long ($max octets)");
    return $s;
}
function dateISO(mixed $s): string {
    ensure(is_string($s) && preg_match('/^\d{4}-\d\d-\d\d$/D',$s) && checkdate((int)substr($s,5,2),(int)substr($s,8),(int)$s),'Date invalide');
    return $s;
}
function configuration(): array {
    $config = Environment::containerPaths(require Installer::path());
    if (isset($config['database'])) {
        $database=$config['database'];
        ensure(is_array($database) && in_array($database['driver']??null,['sqlite','mariadb'],true),'Stockage non configuré',503);
        if (isset($database['password_file'])) {
            $config['database']['password']=Installer::readSecret($database['password_file']);
        }
    }
    $root = realpath($config['storage']);
    $public = realpath(PHP_SAPI==='cli'?($config['public']??dirname(__DIR__).'/public'):$_SERVER['DOCUMENT_ROOT']);
    $inside=static fn($path)=>str_starts_with(strtolower($path.DIRECTORY_SEPARATOR),strtolower($public.DIRECTORY_SEPARATOR));
    if (!$root || !$public || !is_dir($root) || $inside($root) || $inside(__DIR__)) {
        throw new RuntimeException('Stockage privé indisponible');
    }
    $config['storage']=$root;
    Access::mode($config);
    Branding::load($root);
    return $config;
}
