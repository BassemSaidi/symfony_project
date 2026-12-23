<?php
declare(strict_types=1);

namespace App\Service;

final class AccountEditor
{
    private const BASE = [
        'prenom'=>['Prénom',80,true], 'nom'=>['Nom',80,true], 'email'=>['Adresse e-mail',180,true],
        'telephone'=>['Téléphone',32,false], 'departement'=>['Département',80,false],
    ];
    private const PROFILE = [
        'client'=>['adresse'=>['Adresse',255,false], 'ville'=>['Ville',255,false],
            'code_postal'=>['Code postal',20,false], 'type_client'=>['Type de client',80,true]],
        'technicien'=>['specialite'=>['Spécialité',255,false], 'disponible'=>['Disponibilité',1,true]],
    ];

    public function fields(array $account): array
    {
        return self::BASE + (isset($account['profile_id']) ? self::PROFILE[$account['role']] : []);
    }

    public function validate(array $account, array $input): array
    {
        $values = $errors = [];
        $fields = $this->fields($account);
        if (array_diff_key($input,$fields)) $errors['_']='Champ non autorisé.';
        foreach ($fields as $key=>[$label,$max,$required]) {
            $value = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
            if ($key==='email') $value = strtolower($value);
            $values[$key] = $value;
            if ($value==='') {
                if ($required || !array_key_exists($key,$input) || !is_string($input[$key])) $errors[$key]='Champ obligatoire.';
                continue;
            }
            if (!mb_check_encoding($value,'UTF-8') || mb_strlen($value)>$max || preg_match('/[\p{Cc}<>]/u',$value)) {
                $errors[$key]="Valeur incorrecte ou trop longue ($max caractères maximum).";
                continue;
            }
            $valid = match ($key) {
                'email'=>filter_var($value,FILTER_VALIDATE_EMAIL),
                'prenom','nom'=>preg_match("~^\\p{L}[\\p{L}\\p{M} .’'-]*$~uD",$value),
                'departement'=>preg_match("~^[\\p{L}\\p{N}][\\p{L}\\p{M}\\p{N} '&.,()/–-]*$~uD",$value),
                'telephone'=>preg_match('/^\+?[0-9 ().-]+$/D',$value) && preg_match('/^\d{6,15}$/D',preg_replace('/\D/','',$value)),
                'code_postal'=>preg_match('/^[\p{L}\d][\p{L}\d -]*$/uD',$value),
                'disponible'=>in_array($value,['0','1'],true),
                default=>true,
            };
            if (!$valid) $errors[$key]='Format invalide.';
        }
        $values = array_map(static fn(string $value) => $value === '' ? null : $value, $values);
        $general = array_intersect_key($values,self::BASE);
        $profile = array_diff_key($values,self::BASE);
        return compact('errors','general','profile');
    }
}
