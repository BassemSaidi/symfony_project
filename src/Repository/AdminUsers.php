<?php
declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final readonly class AdminUsers
{
    public const ROLES = ['admin'=>'Administrateur','technicien'=>'Technicien','client'=>'Client'];
    public const STATES = ['active'=>'Actif','disabled'=>'Désactivé','archived'=>'Archivé'];
    private const SORT = ['id'=>'u.id','nom'=>'u.nom','email'=>'u.email','departement'=>'u.departement','status'=>'u.actif','created'=>'u.created_at'];
    private const COLUMNS = 'u.id,u.nom,u.prenom,u.email,u.telephone,u.departement,u.actif,u.archived_at,u.created_at,u.roles';

    public function __construct(private Connection $db) {}

    private function present(array $row): array
    {
        $roles = json_decode($row['roles'], true, flags: JSON_THROW_ON_ERROR);
        $row['role'] = array_key_first(array_intersect(User::ROLES, $roles));
        $row['status'] = $row['archived_at'] ? 'archived' : ($row['actif'] ? 'active' : 'disabled');
        unset($row['roles']);
        return $row;
    }

    public function find(int $id, bool $lock=false): ?array
    {
        $row = $this->db->fetchAssociative('SELECT '.self::COLUMNS.',u.session_version FROM app_user u WHERE u.id=?'.($lock?' FOR UPDATE':''), [$id]);
        if (!$row) return null;
        $row = $this->present($row);
        $profile = match ($row['role']) {
            'client'=>'SELECT id profile_id,adresse,ville,code_postal,type_client FROM client WHERE user_id=?',
            'technicien'=>'SELECT id profile_id,matricule,specialite,disponible FROM technicien WHERE user_id=?',
            default=>null,
        };
        if ($profile) {
            $row += $this->db->fetchAssociative($profile.($lock?' FOR UPDATE':''), [$id]) ?: [];
        }
        if (!$lock && isset($row['profile_id'])) {
            $sql = $row['role']==='client'
                ? 'SELECT COUNT(*) interventions FROM intervention i WHERE i.client_id=?'
                : "SELECT COUNT(*) interventions,COUNT(CASE WHEN statut IN ('terminee','cloturee') THEN 1 END) completed FROM intervention WHERE technicien_id=?";
            $row += $this->db->fetchAssociative($sql, [$row['profile_id']]);
        }
        return $row;
    }

    public function summary(int $admin, string $scope=''): array
    {
        $params = $scope ? [json_encode(User::ROLES[$scope])] : [];
        $condition = $scope ? 'JSON_CONTAINS(roles, ?)' : '1=1';
        $counts = $this->db->fetchAssociative(<<<SQL
            SELECT COUNT(*) total,
              COUNT(CASE WHEN archived_at IS NULL AND JSON_CONTAINS(roles,'"ROLE_ADMIN"') THEN 1 END) admin,
              COUNT(CASE WHEN archived_at IS NULL AND JSON_CONTAINS(roles,'"ROLE_CLIENT"') THEN 1 END) client,
              COUNT(CASE WHEN archived_at IS NULL AND JSON_CONTAINS(roles,'"ROLE_TECHNICIEN"') THEN 1 END) technicien,
              COUNT(CASE WHEN archived_at IS NULL AND actif=1 THEN 1 END) active,
              COUNT(CASE WHEN archived_at IS NULL AND actif=0 THEN 1 END) disabled,
              COUNT(archived_at) archived FROM app_user WHERE $condition
            SQL,$params);
        $counts['total'] -= $counts['archived'];
        return [
            'counts'=>$counts,
            'departments'=>$this->db->fetchFirstColumn("SELECT DISTINCT departement FROM app_user WHERE departement IS NOT NULL AND departement<>'' AND $condition ORDER BY departement",$params),
            'unread'=>$this->db->fetchOne("SELECT COUNT(*) FROM notification WHERE user_id=? AND facture_id IS NULL AND type NOT IN ('facture','paiement','facturation') AND lu=0",[$admin]),
        ];
    }

    public function listing(InputBag $input, bool $archives): array
    {
        $q = mb_substr(trim($input->getString('q')),0,100);
        $department = mb_substr($input->getString('department'),0,80);
        $role = $input->getString('role');
        $status = $input->getString('status',$archives?'archived':'');
        $sort = $input->getString('sort','created');
        $dir = $input->getString('dir','desc');
        $size = $input->getInt('size',10);
        $period = $input->getString('period');
        if (!isset(self::SORT[$sort]) || !in_array($dir,['asc','desc'],true)
            || !in_array($size,[10,25,50,100],true) || ($role!=='' && !isset(self::ROLES[$role]))
            || ($status!=='' && !isset(self::STATES[$status])) || !in_array($period,['','1','7','30','custom'],true)) {
            throw new BadRequestHttpException('Filtre non valide.');
        }

        $query = $this->db->createQueryBuilder()->from('app_user','u')
            ->andWhere($status==='archived'?'u.archived_at IS NOT NULL':'u.archived_at IS NULL');
        if ($status==='active' || $status==='disabled') {
            $query->andWhere('u.actif=:active')->setParameter('active',(int) ($status==='active'));
        }
        if ($role!=='') $query->andWhere('JSON_CONTAINS(u.roles,:role)')->setParameter('role',json_encode(User::ROLES[$role]));
        if ($department!=='') $query->andWhere('u.departement=:dept')->setParameter('dept',$department);
        $columns = self::COLUMNS;
        if ($role==='client') {
            $query->leftJoin('u','client','c','u.id=c.user_id');
            $columns .= ',c.ville,c.type_client';
        }
        if ($role==='technicien' || $q!=='') {
            $query->leftJoin('u','technicien','t','u.id=t.user_id');
            $columns .= ',t.matricule,t.specialite,t.disponible';
        }
        if ($q!=='') {
            $query->andWhere("LOCATE(:q,CONCAT_WS(' ',u.id,u.prenom,u.nom,u.prenom,u.email,u.telephone,u.departement,t.matricule))>0")->setParameter('q',$q);
        }

        $from = $to = '';
        if ($period!=='') {
            if ($period==='custom') {
                $from = $input->getString('from');
                $to = $input->getString('to');
                foreach ([$from,$to] as $date) {
                    if (!preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/D',$date) || \DateTimeImmutable::createFromFormat('!Y-m-d',$date)?->format('Y-m-d')!==$date || $from>$to) {
                        throw new BadRequestHttpException('Période non valide.');
                    }
                }
                $start = $from;
                $end = (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d');
            } else {
                $end = date('Y-m-d',strtotime('tomorrow'));
                $start = (new \DateTimeImmutable($end))->modify("-$period days")->format('Y-m-d');
            }
            $query->andWhere('u.created_at>=:start AND u.created_at<:end')->setParameter('start',$start)->setParameter('end',$end);
        }
        $total = (int) $query->select('COUNT(*)')->fetchOne();
        $pages = max(1,(int)ceil($total/$size));
        $page = min($pages,max(1,$input->getInt('page',1)));
        $offset = ($page-1)*$size;
        $query->select($columns)->orderBy(self::SORT[$sort],$dir);
        if ($sort!=='id') $query->addOrderBy('u.id',$dir);
        $rows = array_map($this->present(...),$query->setFirstResult($offset)->setMaxResults($size)->fetchAllAssociative());
        $filters = compact('q','department','role','status','sort','dir','size','period','from','to');
        return compact('filters','rows','total','pages','page','offset');
    }
}
