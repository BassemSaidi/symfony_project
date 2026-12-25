<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

final readonly class InterventionWorkflow
{
    public const STATES=[
        'en_attente'=>['En attente','orange','clock','Demandes reçues'],
        'affectee'=>['Affectée','purple','person-check','Technicien désigné'],
        'planifiee'=>['Planifiée','blue','calendar-check','Créneau réservé'],
        'acceptee'=>['Acceptée','teal','hand-thumbs-up','Accord du technicien'],
        'en_cours'=>['En cours','navy','tools','Travaux en cours'],
        'terminee'=>['Terminée','green','check-circle','Clôtures comprises'],
        'refusee'=>['Refusée','red','arrow-repeat','À réaffecter'],
        'annulee'=>['Annulée','gray','slash-circle','Sans réservation'],
        'cloturee'=>['Clôturée','green','check-all','Dossier clos'],
    ];
    public const ACTIONS=['priorite'=>'Modifier la priorité','affecter'=>'Affecter','planifier'=>'Planifier',
        'replanifier'=>'Replanifier','reaffecter'=>'Réaffecter','annuler'=>'Annuler la demande'];
    public const UNASSIGNED="(i.statut='refusee' OR (i.technicien_id IS NULL AND i.statut NOT IN ('terminee','cloturee','annulee')))";
    public const LATE="(i.date_fin IS NULL AND ((i.statut IN ('en_attente','affectee','planifiee','acceptee') AND i.date_debut IS NULL AND i.date_planifiee<:now)
        OR (i.statut='en_cours' AND i.date_fin_planifiee<:now)))";

    public function __construct(private Connection $db,private TechnicianSlots $slots,private LoggerInterface $logger) {}

    public static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now',new \DateTimeZone('Africa/Tunis'));
    }

    public static function display(array $row): array
    {
        $status=$row['statut'];
        $editable=in_array($status,['en_attente','affectee','planifiee','acceptee','refusee'],true) && !$row['date_debut'] && !$row['date_fin'];
        $slot=null;
        if ($editable) {
            if ($status==='refusee') $slot='reaffecter';
            elseif ($row['technicien_id']) $slot=$row['date_planifiee']?'replanifier':'planifier';
            elseif ($status==='en_attente') $slot='affecter';
        }
        $due=$status==='en_cours'&&!$row['date_fin']?$row['date_fin_planifiee']:($editable && $status!=='refusee'?$row['date_planifiee']:null);
        $late=$due && $due<self::now()->format('Y-m-d H:i:s');
        return compact('editable','slot','late');
    }

    public static function revision(array $row): string
    {
        $parts=[];
        foreach (['id','statut','priorite','categorie_id','technicien_id','date_planifiee','date_fin_planifiee','date_debut','date_fin','version'] as $key) {
            $parts[]=(string)($row[$key]??'');
        }
        return hash('sha256',implode('|',$parts));
    }

    public function apply(User $actor,int $id,string $action,array $input): void
    {
        try {
            $this->db->transactional(function(Connection $db) use($actor,$id,$action,$input) {
                // Only locking reads before reserving the technician: the overlap check must see the latest commit.
                $row=$db->fetchAssociative('SELECT id,priorite,statut,categorie_id,technicien_id,date_planifiee,date_fin_planifiee,date_debut,date_fin FROM intervention WHERE id=? FOR UPDATE',[$id]);
                if (!$row) throw new \DomainException('Intervention inconnue.');
                $event=$db->fetchAssociative('SELECT id,previous_id,action FROM intervention_event WHERE intervention_id=? ORDER BY id DESC LIMIT 1 FOR UPDATE',[$id]);
                $row['version']=$event['id']??null;
                if (($input['revision']??'')!==self::revision($row)) throw new \DomainException('Cette intervention a changé. Actualisez sa fiche.');
                if (!$db->fetchOne('SELECT id FROM app_user WHERE id=? AND actif=1 AND archived_at IS NULL AND session_version=? AND JSON_CONTAINS(roles,?) LOCK IN SHARE MODE',
                    [$actor->getId(),$actor->getSessionVersion(),json_encode('ROLE_ADMIN')])) throw new \DomainException('Accès administrateur expiré.');
                $view=self::display($row);
                if (!$view['editable'] || !isset(self::ACTIONS[$action]) || !in_array($action,['priorite','annuler',$view['slot']],true)) {
                    throw new \DomainException('Action incompatible avec cet état.');
                }
                $note=trim($input['note']??'');
                if (mb_strlen($note)>500 || preg_match('/[<>\x00]/',$note)) throw new \DomainException('Observation invalide (500 caractères maximum).');
                $previous=$row['technicien_id'];
                $details=['note'=>$note,'before'=>[$row['date_planifiee'],$row['date_fin_planifiee']]];
                $changes=[];
                if ($action==='priorite') {
                    $priority=$input['priority']??'';
                    if (!in_array($priority,['1','2','3','4'],true) || (int)$priority===(int)$row['priorite']) throw new \DomainException('Choisissez une priorité différente.');
                    $changes['priorite']=(int)$priority;
                    $details['priority']=[$row['priorite'],$priority];
                } elseif ($action==='annuler') {
                    if (mb_strlen($note)<5) throw new \DomainException('Précisez le motif de l’annulation.');
                    $changes=['statut'=>'annulee','technicien_id'=>null];
                    $details['assignment']='Annulée';
                } else {
                    if (($input['confirm']??'')!=='yes') throw new \DomainException('Confirmation nécessaire.');
                    $tech=filter_var($input['technician']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                    if (!$tech) throw new \DomainException('Technicien invalide.');
                    if ($action==='reaffecter') {
                        $previous=$db->fetchOne("SELECT previous_id FROM intervention_event WHERE intervention_id=? AND action='refus' ORDER BY id DESC LIMIT 1 FOR UPDATE",[$id])?:$previous;
                        if ($tech===(int)$previous) throw new \DomainException('Choisissez un autre technicien.');
                    } elseif ($previous && $tech!==(int)$previous) throw new \DomainException('Le technicien affecté doit être conservé.');
                    [$start,$end]=$this->slots->parse($input);
                    $this->slots->reserve($row,$tech,$start,$end);
                    $changes=['technicien_id'=>$tech,'statut'=>'planifiee','date_planifiee'=>$start->format('Y-m-d H:i:s'),'date_fin_planifiee'=>$end->format('Y-m-d H:i:s')];
                    if ($row['statut']==='planifiee' && $row['date_planifiee']===$changes['date_planifiee'] && $row['date_fin_planifiee']===$changes['date_fin_planifiee']) {
                        throw new \DomainException('Le créneau est inchangé.');
                    }
                    $details['assignment']='En attente de réponse';
                    $details['after']=[$changes['date_planifiee'],$changes['date_fin_planifiee']];
                }
                $db->update('intervention',$changes,['id'=>$id]);
                $updated=$changes+$row;
                $stamp=self::now()->format('Y-m-d H:i:s');
                $db->insert('intervention_event',['intervention_id'=>$id,'actor_id'=>$actor->getId(),'previous_id'=>$previous,
                    'technician_id'=>$updated['technicien_id'],'action'=>$action,'old_status'=>$row['statut'],'new_status'=>$updated['statut'],
                    'created_at'=>$stamp,'details'=>json_encode($details,JSON_THROW_ON_ERROR)]);
                if ($action!=='priorite') {
                    $recipients=$db->fetchFirstColumn('SELECT c.user_id FROM client c JOIN intervention i ON c.id=i.client_id WHERE i.id=? UNION SELECT user_id FROM technicien WHERE id=?',
                        [$id,$updated['technicien_id']??$previous]);
                    foreach ($recipients as $recipient) {
                        $db->insert('notification',['user_id'=>$recipient,'titre'=>"Intervention INT-$id",'type'=>$action,'lu'=>0,'created_at'=>$stamp,
                            'message'=>$action==='annuler'?'Intervention annulée.':'Intervention planifiée le '.$start->format('d/m/Y à H:i').'.']);
                    }
                }
            });
        } catch (\Throwable $e) {
            $this->logger->warning('Intervention refusée : opération {action}, compte {actor}, intervention {id}.',['action'=>$action,'actor'=>$actor->getId(),'id'=>$id]);
            throw $e;
        }
    }
}
