<?php
// Copier hors du web sous config/local.php. Préparer une COPIE privée indépendante.
return [
    // Choisir une seule source de comptes pour cette installation.
    // 'local' fonctionne sans WordPress. Voir docs/installation.md pour le premier administrateur.
    // 'wordpress_oidc' utilise le connecteur distant. Privilégier l'assistant avec test administrateur.
    // 'oidc' => ['issuer'=>'https://site.example.org','client_id'=>'…','client_secret'=>'…'],
    'auth_mode' => 'local',
    'portal' => 'https://finance.example.org',
    'storage' => '/home/COMPTE/copro-finance-private',
    'database' => ['driver'=>'sqlite'],
    // Pour une installation MariaDB, utiliser l’assistant avec une base dédiée vide.
    // 'database'=>['driver'=>'mariadb','host'=>'127.0.0.1','port'=>3306,'name'=>'finance',
    //     'user'=>'finance','password_file'=>'/chemin/prive/mariadb.key','ca'=>'/chemin/prive/ca.pem'],
    'mail' => false,
    'mailer_autoload' => null, // PHPMailer fourni. Facultatif, chemin absolu vers un autoload.php privé.
    // Renseigner les destinations approuvées dans la configuration privée uniquement.
    'mcp_destinations' => [],
    'backup_public_key' => null, // clé publique sodium en base64, facultative
];
