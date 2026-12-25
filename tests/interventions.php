<?php
declare(strict_types=1);

// Continue the isolated client test, keeping its authenticated sessions and real uploaded photo.
use App\Service\{InterventionWorkflow as Flow,PlanningConflictService,TechnicianSlots};
use App\Repository\InterventionDirectory;
use App\Entity\User;
use Psr\Log\NullLogger;

if (PHP_SAPI!=='cli' || !isset($db) || !$db->isTransactionActive()) exit(1);
$id=(int)basename($url);
$base='/admin/interventions';
$path="$base/$id";
$admin=$sessions[3];
$actor=$em->find(User::class,3);
$repo=new InterventionDirectory($db);
$slots=new TechnicianSlots($db,new PlanningConflictService($db));
$flow=new Flow($db,$slots,new NullLogger());
$stamp=date('Y-m-d H:i:s');
foreach ([5,6,7,8,9,10] as $i) {
    $db->insert('app_user',['id'=>$i,'email'=>"team$i@example.invalid",'password'=>'test','roles'=>json_encode([$i===10?'ROLE_ADMIN':'ROLE_TECHNICIEN']),
        'actif'=>(int)($i!==6),'archived_at'=>$i===7?$stamp:null,'created_at'=>$stamp,'prenom'=>'Tech','nom'=>"Test $i"]);
}
$db->insert('specialite',['id'=>1,'nom'=>'Réseau','created_at'=>$stamp,'active'=>1]);
$db->insert('categorie_intervention_specialite',['categorie_id'=>1,'specialite_id'=>1]);
foreach ([4,5,6,7,8,9] as $i) {
    $db->insert('technicien',['id'=>$i,'user_id'=>$i,'matricule'=>"TECH-$i",'disponible'=>(int)($i!==8),'tarif_horaire'=>'0.00']);
    if ($i!==5) $db->insert('technicien_specialite',['technicien_id'=>$i,'specialite_id'=>1]);
}
foreach ([$sessions[4],$a] as $session) {
    verify(visit($session,$base)->getStatusCode()===403 && visit($session,"$path/photos/0")->getStatusCode()===403,'non-admin denied');
}
$jobs=visit($admin,$base);
verify($jobs->isOk() && str_contains($jobs->getContent(),'data-lane="planifiee"'),'admin list and kanban');
$detail=visit($admin,$path);
verify(str_contains($detail->getContent(),'Réseau inaccessible') && visit($admin,"$path/photos/0?download=1")->isOk(),'client to admin with photo');
verify(visit($admin,"$path/photos/4")->getStatusCode()===404,'unknown photo');
verify(visit($admin,"$path/priorite",['priority'=>'1'])->getStatusCode()===403,'admin CSRF');
$filtered=visit($admin,"$base?q=client1&categorie=1&priorite=3&client=11&statut=en_attente",null,[],true);
verify(str_contains($filtered->getContent(),"INT-$id") && !str_contains($filtered->getContent(),'Test 10'),'combined filter and search');
verify(substr_count(visit($admin,"$base?page=2&sort=ancien")->getContent(),'<tr>')===4,'second page');
function changeForm($response,string $path): array {
    $doc=new DOMDocument();
    @$doc->loadHTML($response->getContent());
    $input=[];
    foreach ((new DOMXPath($doc))->query("//form[@action='$path']//input[@type='hidden']") as $node) $input[$node->getAttribute('name')]=$node->getAttribute('value');
    return $input;
}
$priority=changeForm($detail,"$path/priorite");
visit($admin,"$path/priorite",$priority+['priority'=>'4']);
verify($repo->find($id)['priorite']==4 && $repo->counts()['urgente']==1,'priority and counts');
$selection=visit($admin,"$path/techniciens");
verify(str_contains($selection->getContent(),'Recommandé'),'recommendation');
$input=['technician'=>'4','start'=>'2035-05-10T12:00','end'=>'2035-05-12T14:00','confirm'=>'yes']+changeForm($selection,"$path/affecter");
$reject=static function(string $action,array $data,string $label) use($flow,$actor,$id) {
    try { $flow->apply($actor,$id,$action,$data); } catch (DomainException) { verify(true,$label);return; }
    throw new RuntimeException($label);
};
foreach ([5,6,7,8] as $tech) $reject('affecter',['technician'=>(string)$tech]+$input,"ineligible $tech");
$reject('affecter',['start'=>'2020-01-01T00:00']+$input,'past');
$reject('affecter',['end'=>$input['start']]+$input,'invalid end');
$db->insert('indisponibilite',['technicien_id'=>9,'date_debut'=>'2035-05-11 08:00:00','date_fin'=>'2035-05-11 10:00:00','motif'=>'formation','statut'=>'active','created_by'=>3,'created_at'=>$stamp]);
$reject('affecter',['technician'=>'9']+$input,'absence');
[$start,$end]=$slots->parse($input);
preg_match('/data-token="([^"]+)"/',$selection->getContent(),$matches);
$payload=['_token'=>html_entity_decode($matches[1]),'id'=>$id,'technician'=>'9']+$input;
$ajax=visit($admin,'/admin/planning/verifier-conflits',$payload);
verify($ajax->isOk() && count(json_decode($ajax->getContent(),true)['alternatives'])===3,'live conflict endpoint');
$alternatives=$slots->check($repo->find($id),9,$start,$end);
verify(!$alternatives['available'] && count($alternatives['alternatives'])===3,'three alternatives');
visit($admin,"$path/affecter",$input);
$row=$repo->find($id);
verify($row['technicien_id']==4 && $row['statut']==='planifiee' && !$row['date_debut'],'multi-day assignment without actual start');
$reject('affecter',$input,'replay');
$other=Doctrine\DBAL\DriverManager::getConnection($db->getParams());
$other->executeStatement('SET SESSION innodb_lock_wait_timeout=1');
try {
    $competing=new Flow($other,new TechnicianSlots($other,new PlanningConflictService($other)),new NullLogger());
    $competing->apply($em->find(User::class,10),$id,'affecter',$input);
    throw new RuntimeException('Second writer accepted');
} catch (Doctrine\DBAL\Exception\LockWaitTimeoutException) {
    verify(true,'two administrators: second transaction blocked by row lock');
} finally { $other->close(); }
$conflict=new PlanningConflictService($db);
verify(!$conflict->checkSlot(4,$start,$end)['available'] && $conflict->checkSlot(4,$end,$end->modify('+1 hour'))['available'],'overlap and adjacent');
$scheduled=visit($admin,"$path/techniciens");
$change=changeForm($scheduled,"$path/replanifier");
$reject('replanifier',['end'=>'2034-01-01T00:00']+$change+$input,'invalid calendar move');
verify($repo->find($id)['date_planifiee']==='2035-05-10 12:00:00','original slot retained');
$move=['start'=>'2035-05-12T12:00','end'=>'2035-05-13T08:00']+$change+$input;
visit($admin,"$path/replanifier",$move);
verify($repo->find($id)['date_planifiee']==='2035-05-12 12:00:00','move excluding self');
$calendar=visit($admin,'/admin/planning');
$feed=visit($admin,'/admin/planning/evenements?start=2035-05-01&end=2035-05-28&priorite=4&statut=planifiee&categorie=1');
verify(count(json_decode($feed->getContent(),true))===1 && str_contains($feed->getContent(),'editUrl'),'calendar filters');
$record['statut']='en_attente'; $record['date_planifiee']=null;
$db->insert('intervention',$record);
$otherId=(int)$db->lastInsertId();
$db->update('intervention',['date_planifiee'=>'2020-01-01 08:00:00','statut'=>'planifiee','technicien_id'=>9],['id'=>$otherId]);
verify($repo->counts()['retard']==1 && $repo->find($otherId)['late'],'overdue scheduled request');
$db->update('intervention',['date_planifiee'=>null,'statut'=>'affectee'],['id'=>$otherId]);
verify(!$repo->find($otherId)['late'] && $repo->find($otherId)['slot']==='planifier','no date no lateness');
$db->update('intervention',['statut'=>'en_attente','technicien_id'=>null],['id'=>$otherId]);
$ranked=$slots->candidates($repo->find($otherId),$end->modify('+1 week'),$end->modify('+8 days'));
verify($ranked[0]['id']==9 && $ranked[1]['load']===1,'workload ranking');
$db->update('intervention',['statut'=>'refusee','technicien_id'=>null],['id'=>$id]);
$db->insert('intervention_event',['intervention_id'=>$id,'actor_id'=>4,'previous_id'=>4,'action'=>'refus','old_status'=>'planifiee',
    'new_status'=>'refusee','created_at'=>$stamp,'details'=>json_encode(['note'=>'Empêchement confirmé','assignment'=>'Refusée'])]);
$queue=visit($admin,'/admin/reaffectations');
verify(str_contains($queue->getContent(),'Empêchement confirmé') && $conflict->checkSlot(4,$end,$end->modify('+1 hour'))['available'],'refusal and released reservation');
$replacement=visit($admin,"$path/techniciens");
$replace=changeForm($replacement,"$path/reaffecter")+$move;
$reject('reaffecter',$replace,'same technician excluded');
visit($admin,"$path/reaffecter",['technician'=>'9']+$replace);
$history=$repo->history($id);
verify($repo->find($id)['technicien_id']==9 && $history[0]['previous_id']==4 && $history[1]['details']['note']==='Empêchement confirmé','replacement and history');
$cancel=changeForm(visit($admin,$path),"$path/annuler");
visit($admin,"$path/annuler",$cancel+['note'=>'Demande retirée']);
verify($repo->find($id)['statut']==='annulee' && !$repo->find($id)['technicien_id'],'cancel release');
$reject('affecter',['revision'=>Flow::revision($repo->find($id))]+$input,'terminal status');
verify(visit($admin,"$path/terminer",[])->getStatusCode()>=400,'no administrative completion');
