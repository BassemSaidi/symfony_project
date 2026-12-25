<?php
declare(strict_types=1);

use App\Entity\User;
use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

if (PHP_SAPI!=='cli') exit;
require dirname(__DIR__).'/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
$kernel=new Kernel('test',false);
$kernel->boot();
$em=$kernel->getContainer()->get('doctrine')->getManager();
$db=$em->getConnection();
if ($db->fetchOne('SELECT DATABASE()')!=='intervenio_adminmodules_test_client') throw new RuntimeException('Use php tests/isolated.php client');
function verify(bool $result,string $message): void {
    if (!$result) throw new RuntimeException($message);
    echo "OK $message\n";
}
function visit(Session $session,string $path,?array $data=null,array $files=[],bool $ajax=false): Response {
    global $kernel,$db;
    if (!$db->isTransactionActive()) throw new RuntimeException('Lost test transaction');
    $r=Request::create($path,$data===null?'GET':'POST',$data??[],[],$files);
    $r->setSession($session);
    $r->cookies->set($session->getName(),$session->getId());
    if ($ajax) $r->headers->set('X-Requested-With','XMLHttpRequest');
    $res=$kernel->handle($r);
    if ($res->getStatusCode()>=500) throw new RuntimeException("HTTP 500 $path");
    return $res;
}
function hidden(Response $page): array {
    $dom=new DOMDocument();
    @$dom->loadHTML($page->getContent());
    $result=[];
    foreach ((new DOMXPath($dom))->query('//input[@type="hidden"]') as $node) {
        if (in_array($node->getAttribute('name'),['_token','revision','_csrf_token'],true)) $result[$node->getAttribute('name')]=$node->getAttribute('value');
    }
    if (isset($result['_token'])) unset($result['_csrf_token']);
    return $result;
}
function stepPage(Response $r,int $step): bool {
    return str_contains($r->getContent(),"Étape $step sur 4");
}
function advance(Response $page,array $values,array $files=[]): Response {
    global $a,$new;
    return visit($a,$new,$values+hidden($page)+['action'=>'next'],$files);
}
$tmp=[];
$stored=[];
function upload(string $content,string $name): UploadedFile {
    global $tmp;
    $file=tempnam(sys_get_temp_dir(),'int');
    $tmp[]=$file;
    file_put_contents($file,$content);
    return new UploadedFile($file,$name,null,null,true);
}
$db->beginTransaction();
try {
    $guest=new Session(new MockArraySessionStorage());
    $password=bin2hex(random_bytes(16));
    foreach ([1=>'client',2=>'client',3=>'admin',4=>'technicien'] as $uid=>$role) {
        $db->insert('app_user',['id'=>$uid,'email'=>"client$uid@example.invalid",'password'=>password_hash($password,PASSWORD_DEFAULT),
            'roles'=>json_encode([User::ROLES[$role]]),'actif'=>1,'created_at'=>date('Y-m-d H:i:s'),'prenom'=>'Amel','nom'=>'Test']);
        if ($uid<=2) $db->insert('client',['id'=>10+$uid,'user_id'=>$uid,'type_client'=>'particulier']);
        $u=$em->find(User::class,$uid);
        $sessions[$uid]=new Session(new MockArraySessionStorage());
        $sessions[$uid]->set('_security_main',serialize(new UsernamePasswordToken($u,'main',$u->getRoles())));
    }
    $a=$sessions[1];
    $b=$sessions[2];
    $home='/client/dashboard';
    $new='/client/demandes/nouvelle';
    $list='/client/demandes';
    $profile='/client/profil';
    verify(visit($guest,$home)->getStatusCode()===302,'visitor');
    $login=visit($guest,'/login');
    $result=visit($guest,'/login',hidden($login)+['_username'=>'client1@example.invalid','_password'=>$password]);
    verify(str_ends_with((string)$result->headers->get('Location'),'/espace') && visit($guest,'/espace')->isRedirect($home),'login and redirect');
    foreach ([3,4] as $uid) verify(visit($sessions[$uid],$home)->getStatusCode()===403 && visit($sessions[$uid],$list,null,[],true)->getStatusCode()===403,"role $uid denied");
    $empty=visit($a,$home);
    verify(str_contains($empty->getContent(),'Créer ma première demande') && !str_contains($empty->getContent(),'/admin/'),'empty dashboard');
    $info=['nom'=>'Martin','prenom'=>'Amel','telephone'=>'22123456','adresse'=>'12 rue du Test','ville'=>'Tunis','code_postal'=>'1000'];
    $token=hidden(visit($a,$profile));
    verify(visit($a,$profile,$info)->getStatusCode()===403,'csrf');
    $bad=visit($a,$profile,['telephone'=>'x','adresse'=>'<>','code_postal'=>'111']+$info+$token);
    verify(substr_count($bad->getContent(),'aria-invalid')===3,'phone address postal validation');
    verify(str_contains(visit($a,$profile,$info+$token+['roles'=>'admin','actif'=>'0'])->getContent(),'non autorisés'),'protected profile');
    verify(visit($a,$profile,$info+$token)->getStatusCode()===303 && !$db->fetchOne('SELECT adresse FROM client WHERE id=12'),'owner profile');
    verify(str_contains(visit($a,$new)->getContent(),'Aucune catégorie disponible'),'no categories');
    foreach ([1,2,3] as $id) $db->insert('categorie_intervention',['id'=>$id,'nom'=>"Réseau $id",'active'=>(int)($id!==2),'archived_at'=>$id===3?date('Y-m-d H:i:s'):null,'priorite_defaut'=>3]);
    $firstActive=$first=visit($a,$new);
    verify(!str_contains($first->getContent(),'Réseau 2') && !str_contains($first->getContent(),'Réseau 3'),'only active categories');
    verify(advance($first,['category'=>'1','client_id'=>12,'priorite'=>1])->getStatusCode()===403,'protected intervention');
    foreach ([2,3] as $id) {
        $first=advance($first,['category'=>(string)$id]);
        verify(stepPage($first,1),"invalid category $id");
    }
    $second=advance($first,['category'=>'1']);
    verify(stepPage($second,2),'category');
    $second=advance($second,['titre'=>'A','description'=>'<script>test</script>']);
    verify(stepPage($second,2) && !str_contains($second->getContent(),'<script>test'),'title and description');
    $problem=['titre'=>'Réseau inaccessible','description'=>"Déconnexion régulière\nsur le poste de test."];
    foreach ([upload('not an image','image.jpg'),upload(str_repeat('a',5242881),'test.png'),upload('<svg/>','bad.svg')] as $file) {
        $second=advance($second,$problem,['photos'=>[$file]]);
        verify(stepPage($second,2),'invalid image');
    }
    $image=imagecreatetruecolor(20,20);
    ob_start(); imagepng($image); $bytes=ob_get_clean();
    $photo=upload($bytes,'photo.png');
    $second=advance($second,$problem,['photos'=>array_fill(0,6,$photo)]);
    verify(stepPage($second,2) && !$a->get('draft.1')['files'],'five photo limit');
    $third=advance($second,$problem,['photos'=>[$photo]]);
    $stored=$a->get('draft.1')['files'];
    verify(stepPage($third,3) && count($stored)===1 && str_contains($third->getContent(),'12 rue du Test'),'valid photo and saved address');
    verify(visit($a,"$list/brouillon/photos/0")->isOk(),'owner preview');
    verify(visit($b,"$list/brouillon/photos/0")->getStatusCode()===404,'private preview');
    $address=['source'=>'saved','region'=>'Tunis','telephone'=>'22123456','adresse'=>'wrong'];
    $summary=advance($third,$address);
    verify(stepPage($summary,4) && str_contains($summary->getContent(),'12 rue du Test'),'review');
    $third=advance($summary,['action'=>'back3']);
    $address=['source'=>'other','adresse'=>'23 rue de la Paix','ville'=>'Sfax','code_postal'=>'3000','region'=>'Sfax','telephone'=>'22123456'];
    $summary=advance($third,$address);
    verify(stepPage($summary,4) && !$db->fetchOne('SELECT COUNT(*) FROM intervention'),'no early insert');
    $db->update('categorie_intervention',['active'=>0],['id'=>1]);
    $first=advance($summary,['action'=>'send','confirm'=>'yes']);
    verify(stepPage($first,1),'category rechecked');
    $db->update('categorie_intervention',['active'=>1],['id'=>1]);
    $second=advance($first,['category'=>'1']);
    $third=advance($second,$problem);
    $summary=advance($third,$address);
    $final=['action'=>'send','confirm'=>'yes'];
    $sent=advance($summary,$final);
    verify($sent->getStatusCode()===303,'submit PRG');
    $record=$db->fetchAssociative('SELECT * FROM intervention');
    $url="$list/".$record['id'];
    verify($record['client_id']==11 && $record['statut']==='en_attente' && $record['priorite']==3 && !$record['technicien_id'] && str_contains($record['adresse_intervention'],'Sfax'),'owner defaults');
    verify($db->fetchOne('SELECT adresse FROM client WHERE id=11')===$info['adresse'],'unchanged profile');
    $success=visit($a,$url);
    verify(str_contains($success->getContent(),'avec succès') && visit($a,"$url/photos/0")->isOk(),'success and private photo');
    verify(advance($summary,$final)->getStatusCode()===403 && $db->fetchOne('SELECT COUNT(*) FROM intervention')==1,'replay');
    verify(visit($b,$url)->getStatusCode()===404 && visit($b,"$url/photos/0")->getStatusCode()===404,'cross-owner details and photo');
    verify(!str_contains(visit($b,$list,null,[],true)->getContent(),'Réseau inaccessible'),'ajax ownership');
    unset($record['id']);
    for ($i=0;$i<12;$i++) {
        $record['titre']="Test $i";
        $record['date_demande']='2025-01-01 00:00:00';
        $record['statut']=$i===0?'planifiee':'cloturee';
        $record['date_planifiee']=$i===0?'2030-01-01 08:00:00':null;
        $record['priorite']=1;
        $db->insert('intervention',$record);
    }
    $dash=visit($a,$home);
    verify(str_contains($dash->getContent(),'<strong>13</strong>') && substr_count($dash->getContent(),'<tr>')===6 && str_contains($dash->getContent(),'Prochaine intervention'),'stats latest five and upcoming');
    $directory=visit($a,$list);
    $partial=visit($a,"$list?q=inaccessible&category=1&priority=3&status=en_attente&from=2025-02-01&sort=priorite",null,[],true);
    verify(str_contains($partial->getContent(),'Réseau inaccessible') && substr_count($partial->getContent(),'<tr>')===2,'combined filters');
    verify(substr_count(visit($a,"$list?status=terminee&page=2&sort=ancien")->getContent(),'<tr>')===2,'history pagination');
    verify(str_contains(visit($a,"$list?status=en_cours")->getContent(),'Aucune intervention en cours'),'empty status');
    require __DIR__.'/interventions.php';
} finally {
    foreach ($tmp as $path) @unlink($path);
    $storage=new App\Service\Client\PrivateImages(dirname(__DIR__).'/var/client-images/test');
    $storage->remove($stored);
    $storage->remove($stored,false);
    if ($db->isTransactionActive()) $db->rollBack();
}
