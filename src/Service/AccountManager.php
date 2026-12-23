<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\AdminUsers;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;

final readonly class AccountManager
{
    public const ACTIONS = ['activate'=>'Activer','deactivate'=>'Désactiver','archive'=>'Archiver','restore'=>'Restaurer'];

    public function __construct(private Connection $db, private AdminUsers $users, private AccountEditor $editor, private LoggerInterface $logger) {}

    public function audit(int $actor, int $id, string $action, string $result): void
    {
        $this->logger->notice(sprintf('admin.users actor=%d target=%d action=%s result=%s time=%s',
            $actor,$id,$action,$result,date(DATE_ATOM)));
    }

    public function revision(array $account): string
    {
        $keys = $this->editor->fields($account) + array_flip(['id','role','status','session_version','profile_id']);
        return hash('sha256',serialize(array_intersect_key($account,$keys)));
    }

    public function change(User $actor, array $expected, string $action, array $input=[]): array
    {
        $id = (int) $expected['id'];
        try {
            $errors = $this->db->transactional(function (Connection $db) use ($actor,$id,$expected,$action,$input) {
                // Lock administrators in the same order before reading either account.
                $admins = $db->fetchAllKeyValue(<<<'SQL'
                    SELECT id,session_version FROM app_user WHERE actif=1 AND archived_at IS NULL
                    AND JSON_CONTAINS(roles,'"ROLE_ADMIN"') ORDER BY id FOR UPDATE
                    SQL);
                if (!isset($admins[$actor->getId()]) || (int)$admins[$actor->getId()]!==$actor->getSessionVersion()) {
                    throw new \DomainException('Session expirée. Reconnectez-vous.');
                }
                $target = $this->users->find($id,true);
                if (!$target || $this->revision($target)!==$this->revision($expected)) {
                    throw new \DomainException('Ce compte a changé. Actualisez la liste.');
                }
                if ($action==='edit') {
                    if ($target['archived_at']) throw new \DomainException('Restaurez ce compte avant modification.');
                    $data = $this->editor->validate($target,$input);
                    $errors = $data['errors'];
                    $email = $data['general']['email'];
                    if (!isset($errors['email']) && $db->fetchOne('SELECT id FROM app_user WHERE email=? AND id<>?',[$email,$id])) {
                        $errors['email']='Cette adresse est déjà utilisée.';
                    }
                    if ($errors) return $errors;
                    $db->update('app_user',$data['general'],['id'=>$id]);
                    if ($data['profile']) {
                        $db->update($target['role']==='client'?'client':'technicien',$data['profile'],['user_id'=>$id]);
                    }
                    return [];
                }
                if (in_array($action,['archive','deactivate'],true)) {
                    if (isset($admins[$id]) && count($admins)===1) throw new \DomainException('Le dernier administrateur actif doit être conservé.');
                    if ($actor->getId()===$id) throw new \DomainException('Vous ne pouvez pas désactiver ou archiver votre propre compte.');
                }
                $allowed = match ($target['status']) {
                    'archived'=>['restore'], 'active'=>['deactivate','archive'], 'disabled'=>['activate','archive']
                };
                if (!in_array($action,$allowed,true)) throw new \DomainException('Action incompatible avec le statut du compte.');
                $db->executeStatement('UPDATE app_user SET actif=?, archived_at=?, session_version=session_version+1 WHERE id=?',
                    [(int)($action==='activate'),$action==='archive'?date('Y-m-d H:i:s'):null,$id]);
                return [];
            });
        } catch (UniqueConstraintViolationException) {
            $errors = ['email'=>'Cette adresse est déjà utilisée.'];
        } catch (\DomainException $e) {
            $errors = ['_'=>$e->getMessage()];
        } catch (\Throwable) {
            $errors = ['_'=>'Opération impossible. Actualisez la page et réessayez.'];
        }
        $this->audit($actor->getId(),$id,$action,$errors?'refus':'succès');
        return $errors;
    }
}
