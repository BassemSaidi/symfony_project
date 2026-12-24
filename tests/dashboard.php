<?php
// CLI integration check. All fixtures live in connection-local temporary tables.
use App\Entity\User;
use App\Kernel;
use App\Service\DashboardStatistics;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

function verify(bool $ok, string $case): void {
    if (!$ok) throw new RuntimeException($case);
    echo "OK $case\n";
}

foreach (['anonymous'=>302,'client'=>403,'technicien'=>403,'admin'=>200] as $role=>$code) {
    $kernel = new Kernel('dev', (bool) $_SERVER['APP_DEBUG']);
    $kernel->boot();
    $db = $kernel->getContainer()->get('doctrine')->getConnection();
    if (!str_contains((string) $db->fetchOne('SELECT DATABASE()'), 'adminmodules_test')) {
        throw new RuntimeException('Refusing to run fixtures outside the isolated admin-modules test database.');
    }
    $db->beginTransaction();
    $request = Request::create('/admin/dashboard?period=7j&sort=asc&q=Test');
    $session = new Session(new MockArraySessionStorage());
    $request->setSession($session);
    if ($role !== 'anonymous') {
        $user = new User('dashboard@example.invalid', $role);
        $user->setPassword('fixture');
        (new ReflectionProperty(User::class, 'id'))->setValue($user,1);
        $db->insert('app_user', ['id'=>1,'email'=>$user->getUserIdentifier(),'password'=>'fixture',
            'roles'=>json_encode([User::ROLES[$role]]),'actif'=>1,'created_at'=>date('Y-m-d H:i:s')]);
        $session->set('_security_main',serialize(new UsernamePasswordToken($user,'main',$user->getRoles())));
        $request->cookies->set($session->getName(),$session->getId());
    }
    if ($role === 'admin') {
        $stats = new DashboardStatistics($db);
        verify($stats->overview(1)['statuses'] === [], 'empty');
        $db->executeStatement("INSERT INTO client (id,user_id,type_client) VALUES (1,1,'test')");
        $db->insert('app_user', ['id'=>2,'email'=>'dashboard-related@example.invalid','password'=>'fixture',
            'roles'=>json_encode([User::ROLES['client']]),'actif'=>1,'created_at'=>date('Y-m-d H:i:s')]);
        $db->executeStatement("INSERT INTO categorie_intervention (id,nom,priorite_defaut,active) VALUES (1,'Test',2,1)");
        for ($i=1;$i<=9;$i++) {
            $db->executeStatement("INSERT INTO intervention (id,titre,description,adresse_intervention,statut,priorite,date_demande,cout_main_oeuvre,cout_total,client_id,categorie_id)
                VALUES (?, 'Test','Test','Test','en_attente',2,?,0,0,1,1)",[$i,date('Y-m-d H:i:s')]);
        }
        foreach (['7j'=>7,'30j'=>30,'3m'=>3,'12m'=>12] as $period=>$length) {
            $data = $stats->charts($period);
            verify(count($data['activity'])===$length && array_sum($data['activity'])==9
                && $data['states']['en_attente']==9 && $data['categories']['Test']==9 && !isset($data['invoices']), $period);
        }
        $repo = new App\Repository\DashboardInterventions($db);
        verify($repo->search('Test','en_attente','asc',2)['rows'][0]['id']==9 && !$repo->search('%','','desc',1)['total'],'filters');
        $db->executeStatement("INSERT INTO intervention (id,titre,description,adresse_intervention,statut,priorite,date_demande,cout_main_oeuvre,cout_total,client_id,categorie_id)
            VALUES (10,'Autre','Autre','Autre','cloturee',2,?,0,0,1,1)",[date('Y-m-d H:i:s')]);
        $db->executeStatement("INSERT INTO notification (id,titre,message,type,lu,created_at,user_id)
            VALUES (1,'Visible','Message','info',0,NOW(),1),(2,'Masqué','Autre','info',0,NOW(),2)");
        $summary = $stats->overview(1);
        verify($summary['completed'] === 1, 'cloturee');
        verify(!isset($summary['finance']), 'no financial summary');
        $db->executeStatement("INSERT INTO notification (id,titre,message,type,lu,created_at,user_id) VALUES (3,'Hidden','Hidden','facture',0,NOW(),1)");
        $summary = $stats->overview(1);
        verify($summary['unread']==1 && array_column($summary['notifications'],'titre')===['Visible'], 'notifications');
    }
    $response = $kernel->handle($request);
    verify($response->getStatusCode()===$code, "$role ".$response->getStatusCode());
    if ($role === 'admin') {
        verify(!str_contains($response->getContent(), 'Revenus encaissés'), 'no revenue card');
        verify(str_contains($response->getContent(),'INT-8') && !str_contains($response->getContent(),'INT-9'), 'render');
    }
    if ($db->isTransactionActive()) $db->rollBack();
    $db->close();
    $kernel->shutdown();
}
