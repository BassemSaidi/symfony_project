<?php
declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;
use DateTimeImmutable as Date;

final readonly class TechnicianSlots
{
    public function __construct(private Connection $db,private PlanningConflictService $conflicts) {}

    public function parse(array $input): array
    {
        $now=InterventionWorkflow::now();
        foreach (['start','end'] as $key) {
            $raw=$input[$key]??'';
            $date=Date::createFromFormat('!Y-m-d\TH:i',$raw,$now->getTimezone());
            if (!$date || $date->format('Y-m-d\TH:i')!==$raw) throw new \DomainException('Indiquez un début et une fin valides.');
            $dates[]=$date;
        }
        if ($dates[0]<$now) throw new \DomainException('Le début doit être dans le futur.');
        if ($dates[1]<=$dates[0]) throw new \DomainException('La fin doit être postérieure au début.');
        return $dates;
    }

    public function reserve(array $row,int $tech,Date $start,Date $end): void
    {
        $db=$this->db;
        if (!$db->fetchOne('SELECT t.id FROM technicien t JOIN app_user u ON u.id=t.user_id WHERE t.id=? AND u.actif=1 AND u.archived_at IS NULL AND JSON_CONTAINS(u.roles,?) FOR UPDATE',[$tech,json_encode('ROLE_TECHNICIEN')])) {
            throw new \DomainException('Compte technicien inactif ou introuvable.');
        }
        $db->fetchOne('SELECT id FROM categorie_intervention WHERE id=? LOCK IN SHARE MODE',[$row['categorie_id']]);
        $db->fetchFirstColumn('SELECT s.id FROM specialite s JOIN categorie_intervention_specialite c ON s.id=c.specialite_id WHERE c.categorie_id=? LOCK IN SHARE MODE',[$row['categorie_id']]);
        $db->fetchFirstColumn('SELECT specialite_id FROM technicien_specialite WHERE technicien_id=? LOCK IN SHARE MODE',[$tech]);
        $check=$this->conflicts->checkAndLock($tech,$start,$end,$row['categorie_id'],$row['id']);
        if (!$check['available']) throw new \DomainException($check['message']);
    }

    public function check(array $row,int $tech,Date $start,Date $end): array
    {
        if (!$row['slot'] || ($row['slot']==='reaffecter' && $tech===$this->previous($row))
            || (in_array($row['slot'],['planifier','replanifier'],true) && $tech!==(int)$row['technicien_id'])
            || !$this->db->fetchOne('SELECT t.id FROM technicien t JOIN app_user u ON t.user_id=u.id WHERE t.id=? AND JSON_CONTAINS(u.roles,?)',[$tech,json_encode('ROLE_TECHNICIEN')])) {
            throw new \DomainException('Ce technicien ne peut pas être sélectionné.');
        }
        $result=$this->conflicts->checkSlot($tech,$start,$end,$row['categorie_id'],$row['id']);
        $alternatives=[];
        $probe=$result;
        $length=$start->diff($end);
        for ($n=0;!$result['available'] && $n<12 && count($alternatives)<3;++$n) {
            if (!$probe['available']) {
                if (empty($probe['conflict']['end'])) break;
                $start=new Date($probe['conflict']['end'],$start->getTimezone());
                if ($start->format('s')!=='00') $start=$start->modify('+1 minute');
                $start=$start->setTime((int)$start->format('H'),(int)$start->format('i'));
            }
            $end=$start->add($length);
            $probe=$this->conflicts->checkSlot($tech,$start,$end,$row['categorie_id'],$row['id']);
            if ($probe['available']) {
                $alternatives[]=[$start->format('Y-m-d\TH:i'),$end->format('Y-m-d\TH:i')];
                $start=$end;
            }
        }
        return ['available'=>$result['available'],'message'=>$result['message'],'alternatives'=>$alternatives];
    }

    private function previous(array $row): int
    {
        return (int)($this->db->fetchOne("SELECT previous_id FROM intervention_event WHERE intervention_id=? AND action='refus' ORDER BY id DESC LIMIT 1",[$row['id']])?:$row['technicien_id']);
    }

    public function candidates(array $row,Date $start,Date $end): array
    {
        $db=$this->db;
        $category=$row['categorie_id'];
        $active=$db->fetchOne('SELECT active FROM categorie_intervention WHERE id=? AND archived_at IS NULL',[$category]);
        $required=$db->fetchFirstColumn('SELECT specialite_id FROM categorie_intervention_specialite WHERE categorie_id=?',[$category]);
        $skills=[];
        foreach ($db->fetchAllAssociative('SELECT ts.technicien_id tech,s.id,s.nom FROM technicien_specialite ts JOIN specialite s ON ts.specialite_id=s.id WHERE s.active=1 AND s.archived_at IS NULL ORDER BY s.nom') as $s) {
            $skills[$s['tech']][$s['id']]=$s['nom'];
        }
        $work=$db->fetchAllAssociativeIndexed("SELECT technicien_id, SUM(statut='en_cours') running,SUM(statut IN ('planifiee','acceptee','affectee')) planned
            FROM intervention WHERE technicien_id IS NOT NULL AND id<>? GROUP BY technicien_id",[$row['id']]);
        $intervals=$db->fetchAllAssociative(<<<'SQL'
            SELECT technicien_id tech,date_debut a,date_fin b,motif FROM indisponibilite WHERE statut='active' AND date_fin>?
            UNION ALL
            SELECT technicien_id,COALESCE(date_planifiee,IF(statut='en_cours',date_debut,NULL)),
                COALESCE(date_fin_planifiee,IF(statut='en_cours',date_fin,NULL)),NULL FROM intervention
            WHERE technicien_id IS NOT NULL AND id<>? AND statut NOT IN ('annulee','refusee','terminee','cloturee')
            AND (date_fin_planifiee IS NULL OR date_fin_planifiee>?) ORDER BY a
            SQL,[$start->format('Y-m-d H:i:s'),$row['id'],$start->format('Y-m-d H:i:s')]);
        $busy=[];
        foreach ($intervals as $event) if ($event['a']) $busy[$event['tech']][]=$event;
        $excluded=$row['slot']==='reaffecter'?$this->previous($row):null;
        $list=[];
        foreach ($db->fetchAllAssociative("SELECT t.id,t.matricule,t.disponible,u.actif,u.archived_at,TRIM(CONCAT_WS(' ',u.prenom,u.nom)) name,
            JSON_CONTAINS(u.roles,'\"ROLE_TECHNICIEN\"') valid FROM technicien t JOIN app_user u ON u.id=t.user_id") as $person) {
            $id=(int)$person['id'];
            if ($id===$excluded || (in_array($row['slot'],['planifier','replanifier'],true) && $id!==(int)$row['technicien_id'])) continue;
            $specialties=$skills[$id]??[];
            $matches=count(array_intersect($required,array_keys($specialties)));
            $reason=match(true) {
                !$person['actif'] || $person['archived_at'] || !$person['valid']=>'Compte désactivé ou archivé',
                !$active=>'Catégorie inactive',
                $required && !$matches=>'Spécialité incompatible',
                !$person['disponible']=>'Indisponibilité déclarée',
                default=>'',
            };
            $next=$reason?null:$start;
            $duration=$start->diff($end);
            foreach ($busy[$id]??[] as $period) {
                if (!$next) break;
                $a=new Date($period['a'],$start->getTimezone());
                $b=$period['b']?new Date($period['b'],$start->getTimezone()):null;
                if ($b ? PlanningConflictService::overlaps($next,$next->add($duration),$a,$b) : $next->add($duration)>$a) {
                    $reason=$reason?:($period['motif']?ucfirst(PlanningConflictService::motifLabel($period['motif'])):'Créneau occupé');
                    $next=$b;
                }
            }
            $running=(int)($work[$id]['running']??0);
            $planned=(int)($work[$id]['planned']??0);
            $list[]=$person+compact('specialties','matches','reason','next','running','planned')+['load'=>$running+$planned];
        }
        $rank=static fn($p)=>[(int)(bool)$p['reason'],-$p['matches'],$p['load'],$p['next']?->getTimestamp()??PHP_INT_MAX,$p['id']];
        usort($list,static fn($a,$b)=>$rank($a)<=>$rank($b));
        return $list;
    }
}
