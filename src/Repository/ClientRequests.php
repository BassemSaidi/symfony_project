<?php
declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,NotFoundHttpException};

final readonly class ClientRequests
{
    public const STATES = [
        'en_attente'=>['En attente','orange','clock','En attente de traitement'],
        'planifiee'=>['Planifiées','purple','calendar-check','Rendez-vous fixés'],
        'en_cours'=>['En cours','teal','tools','Travaux en cours'],
        'terminee'=>['Terminées','green','check-circle','Clôtures comprises'],
        'annulee'=>['Annulées','red','x-circle','Demandes annulées'],
        'affectee'=>['Affectées','blue','person-check','Technicien désigné'],
        'acceptee'=>['Acceptées','green','check','Prises en charge'],
        'refusee'=>['Refusées','red','x','Demandes refusées'],
    ];
    private const SORT = ['recent'=>'i.date_demande DESC','ancien'=>'i.date_demande ASC','priorite'=>'i.priorite DESC'];
    private const NOTICES = " FROM notification WHERE user_id=? AND facture_id IS NULL AND type NOT IN ('facture','paiement','facturation')";

    public function __construct(private Connection $db) {}

    public function profile(User $user, bool $lock=false): array
    {
        $row=$this->db->fetchAssociative('SELECT c.id,c.adresse,c.ville,c.code_postal,c.type_client,u.prenom,u.nom,u.departement,u.telephone,u.email,u.created_at
            FROM client c JOIN app_user u ON u.id=c.user_id WHERE u.id=? AND u.actif=1 AND u.archived_at IS NULL AND u.session_version=?
            AND JSON_CONTAINS(u.roles,?)'.($lock?' FOR UPDATE':''),[$user->getId(),$user->getSessionVersion(),json_encode('ROLE_CLIENT')]);
        if (!$row) throw new AccessDeniedHttpException('Profil client indisponible.');
        return $row;
    }

    public function unread(User $user): int
    {
        return (int)$this->db->fetchOne('SELECT COUNT(*)'.self::NOTICES.' AND lu=0',[$user->getId()]);
    }

    public function notices(User $user): array
    {
        return $this->db->fetchAllAssociative('SELECT titre,message,lu,created_at'.self::NOTICES.' ORDER BY created_at DESC,id DESC LIMIT 10',[$user->getId()]);
    }

    public function counts(int $client): array
    {
        $counts=$this->db->fetchAllKeyValue('SELECT statut,COUNT(*) FROM intervention WHERE client_id=? GROUP BY statut',[$client]);
        $counts['terminee']=($counts['terminee']??0)+($counts['cloturee']??0);
        unset($counts['cloturee']);
        return ['all'=>array_sum($counts)]+$counts;
    }

    public function upcoming(int $client): array|false
    {
        return $this->db->fetchAssociative("SELECT id,titre,date_planifiee FROM intervention WHERE client_id=?
            AND date_planifiee>=? AND statut IN ('planifiee','acceptee','affectee') ORDER BY date_planifiee LIMIT 1",
            [$client,(new \DateTimeImmutable('now',new \DateTimeZone('Africa/Tunis')))->format('Y-m-d H:i:s')]);
    }

    public function categories(): array
    {
        return $this->db->fetchAllAssociativeIndexed('SELECT id,nom,description,priorite_defaut FROM categorie_intervention WHERE active=1 AND archived_at IS NULL ORDER BY nom');
    }

    public function usedCategories(int $client): array
    {
        return $this->db->fetchAllKeyValue('SELECT DISTINCT c.id,c.nom FROM intervention i JOIN categorie_intervention c ON c.id=i.categorie_id WHERE i.client_id=? ORDER BY c.nom',[$client]);
    }

    public function listing(int $client, ?InputBag $query=null): array
    {
        $size=$query?->getInt('size',10)??5;
        $sort=$query?->getString('sort','recent')??'recent';
        $status=$query?->getString('status','all')??'all';
        $category=$query?->getInt('category',0)??0;
        $priority=$query?->getInt('priority',0)??0;
        $q=mb_substr(trim($query?->getString('q')??''),0,100);
        $from=$query?->getString('from')??'';
        $to=$query?->getString('to')??'';
        if (($query && !in_array($size,[10,25,50],true)) || !isset(self::SORT[$sort]) || $priority<0 || $priority>4 || $category<0
            || ($status!=='all' && !isset(self::STATES[$status])) || ($from && $to && $to<$from)) {
            throw new BadRequestHttpException('Filtres invalides.');
        }
        $builder=$this->db->createQueryBuilder()->from('intervention','i')
            ->join('i','categorie_intervention','c','c.id=i.categorie_id')
            ->where('i.client_id=:client')->setParameter('client',$client);
        foreach (['from'=>$from,'to'=>$to] as $key=>$date) {
            if ($date==='') continue;
            $parsed=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!$parsed || $parsed->format('Y-m-d')!==$date) throw new BadRequestHttpException('Date invalide.');
            if ($key==='from') $builder->andWhere('i.date_demande>=:start')->setParameter('start',$date);
            else $builder->andWhere('i.date_demande<:end')->setParameter('end',$parsed->modify('+1 day')->format('Y-m-d'));
        }
        if ($status==='terminee') $builder->andWhere("i.statut IN ('terminee','cloturee')");
        elseif ($status!=='all') $builder->andWhere('i.statut=:state')->setParameter('state',$status);
        if ($category) $builder->andWhere('i.categorie_id=:cat')->setParameter('cat',$category);
        if ($priority) $builder->andWhere('i.priorite=:priority')->setParameter('priority',$priority);
        if ($q!=='') $builder->andWhere("LOCATE(:term,CONCAT_WS(' ',CONCAT('INT-',i.id),i.titre,c.nom,i.description))>0")->setParameter('term',$q);
        $total=$query?(int)$builder->select('COUNT(*)')->fetchOne():0;
        $pages=max(1,(int)ceil($total/$size));
        $page=max(1,min($pages,$query?->getInt('page',1)??1));
        [$column,$direction]=explode(' ',self::SORT[$sort]);
        $rows=$builder->select('i.id,i.titre,i.priorite,i.statut,i.date_demande,i.date_planifiee,c.nom categorie')
            ->orderBy($column,$direction)->addOrderBy('i.id',$direction)->setFirstResult(($page-1)*$size)->setMaxResults($size)->fetchAllAssociative();
        $filters=compact('q','sort','size','category','status','priority','from','to');
        return compact('rows','filters','total','pages','page');
    }

    public function one(int $client,int $id): array
    {
        $row=$this->db->fetchAssociative('SELECT i.id,i.titre,i.description,i.statut,i.priorite,i.date_demande,i.date_planifiee,i.adresse_intervention,c.nom categorie,d.details
            FROM intervention i JOIN categorie_intervention c ON c.id=i.categorie_id LEFT JOIN client_demande d ON d.intervention_id=i.id
            WHERE i.client_id=? AND i.id=?',[$client,$id]);
        if (!$row) throw new NotFoundHttpException();
        $row['details']=json_decode($row['details']??'[]',true,flags:JSON_THROW_ON_ERROR);
        return $row;
    }
}
