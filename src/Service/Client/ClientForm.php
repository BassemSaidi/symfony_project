<?php
declare(strict_types=1);

namespace App\Service\Client;

use App\Entity\User;
use App\Repository\ClientRequests;
use Doctrine\DBAL\Connection;

final readonly class ClientForm
{
    public const REGIONS=['Ariana','Béja','Ben Arous','Bizerte','Gabès','Gafsa','Jendouba','Kairouan','Kasserine','Kébili','Le Kef','Mahdia','La Manouba','Médenine','Monastir','Nabeul','Sfax','Sidi Bouzid','Siliana','Sousse','Tataouine','Tozeur','Tunis','Zaghouan'];
    public const STEPS=[1=>['category'],2=>['titre','description'],3=>['source','adresse','ville','code_postal','region','complement','acces','telephone'],4=>['confirm']];
    private const PROFILE=['prenom','nom','telephone','adresse','ville','code_postal'];

    public function __construct(private Connection $db,private ClientRequests $requests) {}

    public function read(array $input,array $fields): array
    {
        $values=[];
        foreach ($fields as $field) {
            $value=$input[$field]??'';
            $values[$field]=is_string($value) && mb_check_encoding($value,'UTF-8') ? mb_substr(trim($value),0,5001) : '';
        }
        return $values;
    }

    private function address(array $data,bool $required): array
    {
        $errors=[];
        foreach (['adresse'=>[5,255],'ville'=>[2,100],'complement'=>[1,150],'acces'=>[1,300]] as $key=>[$min,$max]) {
            $v=$data[$key]??'';
            if ($v==='' && (!$required || !in_array($key,['adresse','ville'],true))) continue;
            if (mb_strlen($v)<$min || mb_strlen($v)>$max || !preg_match('/\p{L}/u',$v) || preg_match('/[<>\p{Cc}]/u',$v)) {
                $errors[$key]="Saisissez entre $min et $max caractères, avec au moins une lettre.";
            }
        }
        if ($data['code_postal']!=='' && !preg_match('/^\d{4}$/D',$data['code_postal'])) $errors['code_postal']='Indiquez un code postal tunisien de 4 chiffres.';
        if (($required || $data['telephone']!=='') && !preg_match('/^(?:(?:\+|00)216[ .-]?)?(?:\d[ .-]?){7}\d$/D',$data['telephone'])) {
            $errors['telephone']='Indiquez 8 chiffres, avec ou sans +216.';
        }
        return $errors;
    }

    public function profile(User $user,array $input): array
    {
        $values=$this->read($input,self::PROFILE);
        $errors=$this->address($values,false);
        if (array_diff(array_keys($input),[...self::PROFILE,'_token']) || array_diff(self::PROFILE,array_keys($input)) || array_filter($input,'is_array')) {
            $errors['_']='Ce formulaire contient des champs non autorisés ou manquants.';
        }
        foreach (['prenom','nom'] as $key) {
            if (!preg_match("~^\\p{L}[\\p{L}\\p{M} .’'-]{0,79}$~uD",$values[$key])) $errors[$key]='Indiquez un nom valide (80 caractères maximum).';
        }
        if (!$errors) {
            $this->db->transactional(function(Connection $db) use($values,$user) {
                $client=$this->requests->profile($user,true);
                $data=array_map(static fn($v)=>$v===''?null:$v,$values);
                $personal=array_intersect_key($data,array_flip(['prenom','nom','telephone']));
                $db->update('app_user',$personal,['id'=>$user->getId()]);
                $db->update('client',array_diff_key($data,$personal),['id'=>$client['id'],'user_id'=>$user->getId()]);
            });
        }
        return [$values,$errors];
    }

    public function validate(int $step,array $data,array $categories): array
    {
        $errors=[];
        if ($step===1 && !isset($categories[$data['category']])) $errors['category']='Choisissez une catégorie disponible.';
        if ($step===2) {
            foreach (['titre'=>[5,255],'description'=>[15,5000]] as $key=>[$min,$max]) {
                $v=$data[$key];
                if (mb_strlen($v)<$min || mb_strlen($v)>$max || !preg_match('/[\p{L}\p{N}]/u',$v) || preg_match('/[<>\x00]/',$v)) {
                    $errors[$key]="Indiquez entre $min et $max caractères, sans balise HTML.";
                }
            }
        }
        if ($step===3) {
            $errors=$this->address($data,true);
            if (!in_array($data['source'],['saved','other'],true)) $errors['source']='Choisissez une adresse.';
            if (!in_array($data['region'],self::REGIONS,true)) $errors['region']='Choisissez votre gouvernorat.';
        }
        if ($step===4 && $data['confirm']!=='yes') $errors['confirm']='Veuillez confirmer les informations.';
        return $errors;
    }
}
