<?php
declare(strict_types=1);

namespace App\Repository;

use App\Service\InterventionWorkflow as Flow;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpKernel\Exception\{BadRequestHttpException,NotFoundHttpException};

final readonly class InterventionDirectory
{
    private const SELECT = "i.id,i.titre,i.client_id,i.categorie_id,i.technicien_id,i.statut,i.priorite,i.date_demande,
        i.date_planifiee,i.date_fin_planifiee,i.date_debut,i.date_fin,c.nom categorie,
        TRIM(CONCAT_WS(' ',u.prenom,u.nom)) client,TRIM(CONCAT_WS(' ',v.prenom,v.nom)) technician,t.matricule,
        (SELECT COUNT(*) FROM intervention_event h WHERE h.intervention_id=i.id AND h.action='reaffecter') replacements,
        (SELECT h.id FROM intervention_event h WHERE h.intervention_id=i.id AND h.action='refus' ORDER BY h.id DESC LIMIT 1) refusal";
    private const SORT=['recent'=>'i.date_demande DESC','ancien'=>'i.date_demande ASC','urgence'=>'i.priorite DESC','faible'=>'i.priorite ASC','planning'=>'i.date_planifiee ASC'];

    public function __construct(private Connection $db) {}

    private function query(): \Doctrine\DBAL\Query\QueryBuilder
    {
        return $this->db->createQueryBuilder()->from('intervention','i')
            ->join('i','client','cl','cl.id=i.client_id')->join('cl','app_user','u','u.id=cl.user_id')
            ->join('i','categorie_intervention','c','c.id=i.categorie_id')
            ->leftJoin('i','technicien','t','t.id=i.technicien_id')->leftJoin('t','app_user','v','v.id=t.user_id');
    }

    public function counts(): array
    {
        $states=$this->db->fetchAllKeyValue('SELECT statut,COUNT(*) FROM intervention GROUP BY statut');
        $extra=$this->db->fetchAssociative('SELECT COUNT(*) total,COUNT(CASE WHEN '.Flow::UNASSIGNED.' THEN 1 END) libre,
            COUNT(CASE WHEN i.priorite=4 THEN 1 END) urgente,COUNT(CASE WHEN '.Flow::LATE.' THEN 1 END) retard FROM intervention i',
            ['now'=>Flow::now()->format('Y-m-d H:i:s')]);
        $states['terminee']=($states['terminee']??0)+($states['cloturee']??0);
        return $extra+$states;
    }

    public function options(): array
    {
        return [
            'categorie'=>$this->db->fetchAllKeyValue('SELECT id,nom FROM categorie_intervention ORDER BY nom'),
            'client'=>$this->db->fetchAllKeyValue("SELECT c.id,CONCAT('#',c.id,' ',CONCAT_WS(' ',u.prenom,u.nom)) FROM client c JOIN app_user u ON u.id=c.user_id ORDER BY u.nom"),
            'technicien'=>$this->db->fetchAllKeyValue("SELECT t.id,CONCAT_WS(' ',u.prenom,u.nom,t.matricule) FROM technicien t JOIN app_user u ON u.id=t.user_id ORDER BY u.nom"),
            'departement'=>$this->db->fetchAllKeyValue("SELECT DISTINCT departement,departement FROM app_user WHERE departement<>'' ORDER BY departement"),
        ];
    }

    public function search(InputBag $input,bool $refused): array
    {
        $filters=[];
        foreach (['q','statut','priorite','categorie','client','technicien','departement','creation','planning','affectation','urgente','retard','sort','size'] as $field) {
            $value=trim($input->getString($field));
            if (mb_strlen($value)>120) throw new BadRequestHttpException();
            if ($value!=='') $filters[$field]=$value;
        }
        if ($refused) $filters['statut']='refusee';
        $sort=$filters['sort']??'recent';
        $size=$filters['size']??'10';
        $status=$filters['statut']??'';
        if (!isset(self::SORT[$sort]) || !in_array($size,['10','25','50','100'],true) || ($status && !isset(Flow::STATES[$status]))) {
            throw new BadRequestHttpException();
        }
        $size=(int)$size;
        $b=$this->query();
        if ($status==='terminee') $b->andWhere("i.statut IN ('terminee','cloturee')");
        elseif ($status!=='') $b->andWhere('i.statut=:status')->setParameter('status',$status);
        foreach (['priorite'=>'i.priorite','categorie'=>'i.categorie_id','client'=>'i.client_id','technicien'=>'i.technicien_id','departement'=>'u.departement'] as $key=>$col) {
            if (!isset($filters[$key])) continue;
            if ($key!=='departement' && (!ctype_digit($filters[$key]) || (int)$filters[$key]<1 || ($key==='priorite' && (int)$filters[$key]>4))) throw new BadRequestHttpException();
            $b->andWhere("$col=:$key")->setParameter($key,$filters[$key]);
        }
        foreach (['creation'=>'i.date_demande','planning'=>'i.date_planifiee'] as $key=>$column) {
            if (!isset($filters[$key])) continue;
            $day=\DateTimeImmutable::createFromFormat('!Y-m-d',$filters[$key]);
            if (!$day || $day->format('Y-m-d')!==$filters[$key]) throw new BadRequestHttpException();
            $b->andWhere("$column>=:$key AND $column<:end$key")->setParameter($key,$filters[$key])->setParameter('end'.$key,$day->modify('+1 day')->format('Y-m-d'));
        }
        if (isset($filters['affectation'])) $b->andWhere(match($filters['affectation']){
            'libre'=>Flow::UNASSIGNED,'prise'=>"i.technicien_id IS NOT NULL AND i.statut NOT IN ('refusee','annulee')",default=>throw new BadRequestHttpException()
        });
        foreach (['urgente','retard'] as $key) if (isset($filters[$key]) && $filters[$key]!=='1') throw new BadRequestHttpException();
        if (isset($filters['urgente'])) $b->andWhere('i.priorite=4');
        if (isset($filters['retard'])) $b->andWhere(Flow::LATE)->setParameter('now',Flow::now()->format('Y-m-d H:i:s'));
        if (isset($filters['q'])) $b->andWhere("LOCATE(:q,CONCAT_WS(' ',CONCAT('INT-',i.id),i.titre,i.description,u.prenom,u.nom,u.prenom,u.email,
            v.prenom,v.nom,v.prenom,t.matricule,c.nom,i.adresse_intervention))>0")->setParameter('q',$filters['q']);
        $total=(int)$b->select('COUNT(*)')->fetchOne();
        $pages=max(1,(int)ceil($total/$size));
        $page=min($pages,max(1,$input->getInt('page',1)));
        [$column,$direction]=explode(' ',self::SORT[$sort]);
        $rows=$b->select(self::SELECT)->orderBy($column,$direction)->addOrderBy('i.id',$direction)
            ->setMaxResults($size)->setFirstResult(($page-1)*$size)->fetchAllAssociative();
        $ids=array_values(array_filter(array_column($rows,'refusal')));
        $refusals=$ids?$this->db->fetchAllAssociativeIndexed("SELECT h.id,h.created_at,h.details,t.matricule FROM intervention_event h
            LEFT JOIN technicien t ON t.id=h.previous_id WHERE h.id IN (?)",[$ids],[\Doctrine\DBAL\ArrayParameterType::INTEGER]):[];
        foreach ($rows as &$row) {
            $event=$refusals[$row['refusal']]??null;
            if ($event) $row['refused']=$event+json_decode($event['details'],true,flags:JSON_THROW_ON_ERROR);
            $row+=Flow::display($row);
        }
        unset($row);
        return compact('rows','filters','total','page','pages');
    }

    public function find(int $id): array
    {
        $row=$this->query()->leftJoin('i','client_demande','d','d.intervention_id=i.id')
            ->select(self::SELECT.',i.description,i.adresse_intervention,u.email,u.telephone,u.departement,d.details,
                v.email tech_email,v.telephone tech_phone,t.disponible,v.actif,v.archived_at,
                (SELECT MAX(h.id) FROM intervention_event h WHERE h.intervention_id=i.id) version')
            ->where('i.id=:id')->setParameter('id',$id)->fetchAssociative();
        if (!$row) throw new NotFoundHttpException();
        $row['details']=json_decode($row['details']??'[]',true,flags:JSON_THROW_ON_ERROR);
        $row['skills']=$this->db->fetchFirstColumn('SELECT s.nom FROM specialite s JOIN technicien_specialite x ON x.specialite_id=s.id WHERE x.technicien_id=? AND s.active=1 AND s.archived_at IS NULL',[$row['technicien_id']]);
        return $row+Flow::display($row);
    }

    public function history(int $id): array
    {
        $events=$this->db->fetchAllAssociative("SELECT h.*,p.matricule previous_name,t.matricule tech_name,CONCAT_WS(' ',a.prenom,a.nom) actor
            FROM intervention_event h JOIN app_user a ON a.id=h.actor_id LEFT JOIN technicien p ON p.id=h.previous_id
            LEFT JOIN technicien t ON t.id=h.technician_id WHERE h.intervention_id=? ORDER BY h.id DESC",[$id]);
        foreach ($events as &$event) $event['details']=json_decode($event['details'],true,flags:JSON_THROW_ON_ERROR);
        return $events;
    }
}
