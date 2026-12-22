<?php
declare(strict_types=1);
namespace CoproFinance;

/** Une action et ses PDF internes dans la transaction d’écriture de l’API. */
final class ActionFiles {
    public static function save(Portal $portal,string $year,array $p,array $paths): array {
        $portal->user->editor();
        $s=$portal->s;
        Modules::check($s,'action');
        $exercise=$s->year($year);
        ensure($exercise['state']!=='Archivé','Exercice archivé',403);
        ensure(($p['destination']??null)===$year && ($p['exerciseRev']??null)===$exercise['rev'],
            'L’exercice a changé. Vérifiez la destination et les pièces de l’action.',409);
        ensure(($p['kind']??null)==='action' && is_array($p['data']??null),'Action attendue.');
        ensure(($p['confirm']??null)===true,'Vérifiez les pièces avant de les joindre à cette action.',400);
        $attachments=$p['attachments']??null;
        ensure(is_array($attachments) && array_is_list($attachments) && array_is_list($paths)
            && count($attachments)===count($paths) && count($paths)>=1 && count($paths)<=5,
            'Vérifiez les titres et les fichiers. Joignez de 1 à 5 PDF par envoi.');

        $data=$p['data'];
        $old=null;
        if (isset($p['id'])) {
            $old=$s->one("SELECT data,rev FROM records WHERE exercise=? AND kind='action' AND id=? AND deleted=0",
                [$year,plain($p['id'],64)]);
            ensure($old!==null,'Action introuvable ou dans la corbeille.',404);
            // Un client qui omet un lien le conserve. Une liste fournie explicitement
            // reflète les ajouts et les retraits voulus dans le formulaire.
            $data+=array_intersect_key(decode($old['data']),['references'=>true,'document'=>true]);
        }
        ensure(($old['rev']??0)===($p['rev']??null),'Cette action a changé. Actualisez le tableau.',409);
        $refs=$data['references']??[];
        ensure(is_array($refs) && array_is_list($refs) && count($refs)+count($paths)<=25,
            'Une action peut contenir jusqu’à 25 références PDF.');
        $bytes=0;
        $created=[];
        foreach ($paths as $i=>$path) {
            ensure(is_string($path) && is_file($path) && !is_link($path),'Pièce indisponible.');
            $bytes+=filesize($path);
            ensure($bytes<=Vault::MAX,'Les PDF sont limités à 20 Mio au total.',413);
            $title=trim(plain($attachments[$i]['title']??null,500));
            $meta=['title'=>$title,'category'=>'Pièce jointe à une action','source'=>'Actions','share'=>false];
            try {
                $saved=Records::save($portal,$year,['kind'=>'document','rev'=>0,'data'=>$meta],$path);
            } catch (Problem $error) {
                $duplicate=$error->details['duplicate']??null;
                if (!$duplicate) throw $error;
                // Ne jamais proposer un lien vers un document qui sera annulé avec le lot.
                ensure(!isset($created[$duplicate['id']]),'Ce PDF figure deux fois dans votre sélection. Retirez le doublon.',409);
                ensure($duplicate['current'] && !DocumentLibrary::isRestricted($s,$year,$duplicate['file']),
                    'Ce PDF correspond à une ancienne version ou à une version signalée. Vérifiez-le dans Documents.',409);
                throw new Problem(409,'Ce PDF existe déjà dans cet exercice. Retirez-le de l’envoi et liez le document existant à l’action.',
                    ['duplicate'=>$duplicate]);
            }
            $document=$saved['id'];
            $created[$document]=true;
            $file=$s->one('SELECT id FROM files WHERE exercise=? AND document=?',[$year,$document])['id'];
            $refs[]=['document'=>$document,'file'=>$file,'page'=>1];
        }
        $data['references']=$refs;
        // Records valide aussi les références antérieures et les liens entre modules.
        // Tout échec fait annuler les lignes et les fichiers créés par Vault::put.
        return Records::save($portal,$year,['data'=>$data]+$p);
    }
}
