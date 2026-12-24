<?php
declare(strict_types=1);

use App\Entity\User;
use App\Kernel;
use App\Repository\AdminUsers;
use App\Security\AccountChecker;
use App\Service\{AccountEditor,AccountManager};
use Psr\Log\NullLogger;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\{Request,Response,InputBag};
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\DisabledException;

if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

function check(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "OK $label\n";
}

function login(User $user): Session {
    $session = new Session(new MockArraySessionStorage());
    $session->set('_security_main',serialize(new UsernamePasswordToken($user,'main',$user->getRoles())));
    return $session;
}

function token(string $html,string $action): string {
    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    $node = (new DOMXPath($dom))->query("//form[@action='$action']//input[@name='_token']")->item(0);
    if (!$node) throw new RuntimeException("Form missing $action");
    return $node->getAttribute('value');
}

$kernel = new Kernel('test',false);
$kernel->boot();
$container = $kernel->getContainer();
$em = $container->get('doctrine')->getManager();
$db = $em->getConnection();
if (!str_contains((string) $db->fetchOne('SELECT DATABASE()'), 'adminmodules_test')) {
    throw new RuntimeException('Refusing to run fixtures outside the isolated admin-modules test database.');
}
$db->beginTransaction();
$db->executeStatement('SET @users_test=1');
$guard = static function () use ($db) {
    if ((int)$db->fetchOne('SELECT @users_test')!==1) throw new RuntimeException('Test connection lost');
};
$container->get('event_dispatcher')->addListener('kernel.request',$guard,100);
$repo = new AdminUsers($db);
$manager = new AccountManager($db,$repo,new AccountEditor(),new NullLogger());
check(!$repo->listing(new InputBag(),false)['total'],'empty');
for ($id=1;$id<=15;$id++) {
    $role = match($id) {1=>'admin',3=>'technicien',default=>'client'};
    $db->insert('app_user',['id'=>$id,'email'=>"test$id@example.invalid",'password'=>'test-only','roles'=>json_encode([User::ROLES[$role]]),
        'actif'=>1,'session_version'=>0,'created_at'=>date('Y-m-d H:i:s'),'prenom'=>'Alice','nom'=>'Test','departement'=>'IT']);
}
$db->insert('client',['id'=>12,'user_id'=>2,'type_client'=>'particulier']);
$db->insert('categorie_intervention',['id'=>1,'nom'=>'Test catégorie','priorite_defaut'=>2,'active'=>1]);
$db->insert('technicien',['id'=>13,'user_id'=>3,'matricule'=>'ABC-123','disponible'=>1,'tarif_horaire'=>'12.00']);
$db->insert('intervention',['id'=>1,'client_id'=>12,'technicien_id'=>13,'statut'=>'cloturee','titre'=>'Test','description'=>'Test',
    'adresse_intervention'=>'Test','priorite'=>1,'date_demande'=>date('Y-m-d H:i:s'),'cout_main_oeuvre'=>0,'cout_total'=>0,'categorie_id'=>1]);
$db->insert('facture',['id'=>1,'intervention_id'=>1,'numero'=>'TEST','montant_materiel'=>0,'montant_main_oeuvre'=>0,'montant_ht'=>0,
    'montant_ttc'=>0,'date_emission'=>date('Y-m-d H:i:s'),'statut_paiement'=>'en_attente']);
$admin = $em->find(User::class,1);
$client = $em->find(User::class,2);
$tech = $em->find(User::class,3);
$session = login($admin);
$http = static function(string $url, ?Session $session=null, ?array $post=null, bool $ajax=false) use ($kernel,$guard): Response {
    $guard();
    $req = Request::create($url,$post===null?'GET':'POST',$post??[]);
    if ($ajax) $req->headers->set('X-Requested-With','XMLHttpRequest');
    $req->setSession($session??new Session(new MockArraySessionStorage()));
    if ($session) $req->cookies->set($session->getName(),$session->getId());
    return $kernel->handle($req);
};
$root = '/admin/users';
check($http($root)->getStatusCode()===302,'visitor');
check($http($root,login($client))->getStatusCode()===403,'client denied');
check($http($root,login($tech))->getStatusCode()===403,'technician denied');
$list = $http($root,$session);
check($list->isOk() && str_contains($list->getContent(),'test15@example.invalid'),'admin list');
$clients = $http('/admin/clients?role=technicien&sort=id&dir=asc',$session);
check($clients->isOk() && str_contains($clients->getContent(),'<h1>Clients</h1>')
    && str_contains($clients->getContent(),'Particulier') && !str_contains($clients->getContent(),'test3@example.invalid')
    && str_contains($clients->getContent(),'href="/admin/clients" aria-current="page"'),'clients page');
$technicians = $http('/admin/techniciens',$session);
check($technicians->isOk() && str_contains($technicians->getContent(),'<h1>Techniciens</h1>')
    && str_contains($technicians->getContent(),'ABC-123') && !str_contains($technicians->getContent(),'test2@example.invalid'),
    'technicians page');
check($http("$root?role=client",$session)->isRedirect('/admin/clients'),'role navigation');
check(str_contains($http('/admin/clients?page=2',$session,null,true)->getContent(),'/admin/clients?'),'scoped pagination');
$partial = $http("$root?role=technicien&status=active&q=ABC-123&department=IT&period=7",$session,null,true);
check(str_contains($partial->getContent(),'test3@example.invalid') && !str_contains($partial->getContent(),'test2@example.invalid'),'dynamic filters');
foreach (['asc'=>11,'desc'=>5] as $dir=>$first) {
    $result = $repo->listing(new InputBag(['sort'=>'id','dir'=>$dir,'page'=>'2']),false);
    check((int)$result['rows'][0]['id']===$first && count($result['rows'])===5,"pagination $dir");
}
$today = date('Y-m-d');
check($repo->listing(new InputBag(['period'=>'custom','from'=>$today,'to'=>$today,'size'=>'25']),false)['total']===15,'custom dates');
check($http("$root?sort=unknown",$session)->getStatusCode()===400,'sort whitelist');
$details = $http("$root/2",$session)->getContent();
check(!str_contains($details,'Factures') && str_contains($details,'Interventions') && !str_contains($details,'test-only'),'details');
check($repo->find(3)['completed']==1,'technician history');
$edit = $http("$root/2/edit",$session)->getContent();
$form = ['prenom'=>'Alice','nom'=>'Martin','email'=>'test3@example.invalid','telephone'=>'+216 11111111','departement'=>'IT','ville'=>'Tunis',
    'code_postal'=>'1000','type_client'=>'particulier','adresse'=>'Rue'];
check($http("$root/2/edit",$session,$form)->getStatusCode()===403,'CSRF');
$form['_token'] = token($edit,"$root/2/edit");
check($http("$root/2/edit",$session,$form)->getStatusCode()===422,'duplicate email');
$form['email']='test2@example.invalid';
check($http("$root/2/edit",$session,$form,true)->getStatusCode()===204 && $repo->find(2)['ville']==='Tunis','edit');
check($http("$root/2/edit",$session,$form)->getStatusCode()===403,'stale form');
check((bool)$manager->change($admin,$repo->find(1),'deactivate'),'last admin');
$db->update('app_user',['roles'=>'["ROLE_ADMIN"]'],['id'=>15]);
check((bool)$manager->change($admin,$repo->find(1),'archive'),'self');
$change = static function(string $action) use ($http,$root,$session) {
    $html = $http("$root/2",$session)->getContent();
    $url = "$root/2/$action";
    check($http($url,$session,['_token'=>token($html,$url)],true)->getStatusCode()===204,$action);
};
$old = login($client);
$change('deactivate');
$em->clear();
$disabled = $em->find(User::class,2);
try {
    (new AccountChecker())->checkPostAuth($disabled);
    throw new RuntimeException('Disabled login allowed');
} catch (DisabledException) { check(true,'disabled login blocked'); }
check($http('/client/dashboard',$old)->getStatusCode()===302,'session revoked');
$change('activate');
check($http('/client/dashboard',login($client))->getStatusCode()===302,'old session after reactivation');
$change('archive');
check($repo->find(2)['status']==='archived' && $repo->listing(new InputBag(),true)['total']===1,'archived');
check((bool)$manager->change($admin,$repo->find(2),'activate'),'cannot activate archived');
check($http("$root/archives",$session)->isOk(),'archive view');
$profile = ['prenom'=>'Alice','nom'=>'Test','email'=>'test2@example.invalid','telephone'=>'','departement'=>'IT',
    'specialite'=>'Réseaux','tarif_horaire'=>'-2','disponible'=>'0'];
$errors = $manager->change($admin,$repo->find(3),'edit',$profile);
check(isset($errors['email'],$errors['_']),'archived address reserved and forbidden field rejected');
$profile['email']='test3@example.invalid';
unset($profile['tarif_horaire']);
check(!str_contains($http("$root/3/edit",$session)->getContent(),'tarif_horaire'),'no hourly rate input');
check(!$manager->change($admin,$repo->find(3),'edit',$profile) && $repo->find(3)['specialite']==='Réseaux','technician update');
check($db->fetchOne('SELECT tarif_horaire FROM technicien WHERE id=13')==12,'existing rate unchanged');
check(!$manager->change($admin,$repo->find(3),'deactivate'),'disable technician');
$em->clear();
$work = new App\Entity\Intervention(new App\Entity\Client($client),new App\Entity\CategorieIntervention('Test'),'Test','Test','Test');
try {
    $work->setTechnicien($em->find(App\Entity\Technicien::class,13));
    throw new RuntimeException('Disabled assignment allowed');
} catch (DomainException) { check(true,'assignment refused'); }
check(str_contains($http('/admin/clients?status=archived',$session)->getContent(),'test2@example.invalid'),'client archives');
$change('restore');
check($repo->find(2)['status']==='disabled' && $repo->find(2)['interventions']==1 && $repo->find(2)['profile_id']==12,'disabled restoration with history');
$invite = $http('/admin/invitations?role=technicien',$session);
check($invite->isOk() && str_contains($invite->getContent(),'value="technicien" selected'),'invitation role');
if ($db->isTransactionActive()) $db->rollBack();
$db->close();
