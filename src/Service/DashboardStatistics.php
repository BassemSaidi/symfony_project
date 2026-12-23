<?php
namespace App\Service;

use Doctrine\DBAL\Connection;

final readonly class DashboardStatistics
{
    public const PERIODS = ['7j'=>'7 derniers jours', '30j'=>'30 derniers jours', '3m'=>'3 derniers mois', '12m'=>'12 derniers mois'];

    public function __construct(private Connection $db) {}

    public function overview(int $admin): array
    {
        $db = $this->db;
        $statuses = $db->fetchAllKeyValue('SELECT statut, COUNT(*) FROM intervention GROUP BY statut');
        $accounts = $db->fetchAssociative(<<<'SQL'
            SELECT COUNT(*) users,
                COUNT(CASE WHEN JSON_CONTAINS(roles,'"ROLE_CLIENT"') THEN 1 END) clients,
                COUNT(CASE WHEN JSON_CONTAINS(roles,'"ROLE_TECHNICIEN"') THEN 1 END) techs
            FROM app_user
            SQL);
        $available = $db->fetchOne('SELECT COUNT(*) FROM technicien t JOIN app_user u ON u.id=t.user_id WHERE t.disponible=1 AND u.actif=1');
        $now = time();
        $invites = $db->fetchAssociative("SELECT COUNT(CASE WHEN expires_at>? THEN 1 END) pending,
            COUNT(CASE WHEN expires_at<=? THEN 1 END) expired FROM account_invitation WHERE state='pending'", [$now, $now]);
        $stock = $db->fetchOne('SELECT COUNT(*) FROM materiel WHERE quantite_stock<=seuil_alerte');
        $unassigned = $db->fetchOne('SELECT COUNT(*) FROM intervention WHERE technicien_id IS NULL');
        $finance = $db->fetchAssociative("SELECT COUNT(*) AS unpaid FROM facture
            WHERE statut_paiement IN ('en_attente','impayee','impaye','en_retard')");
        $unread = $db->fetchOne('SELECT COUNT(*) FROM notification WHERE user_id=? AND lu=0', [$admin]);
        $notifications = $db->fetchAllAssociative('SELECT titre, message, lu, created_at FROM notification WHERE user_id=? ORDER BY created_at DESC,id DESC LIMIT 5', [$admin]);

        $completed = ($statuses['terminee'] ?? 0) + ($statuses['cloturee'] ?? 0);

        return compact('accounts','available','statuses','completed','invites','stock','unassigned','finance','unread','notifications');
    }

    public function charts(string $period): array
    {
        $end = new \DateTimeImmutable('tomorrow');
        $monthly = str_ends_with($period, 'm');
        $start = $monthly
            ? (new \DateTimeImmutable('first day of this month midnight'))->modify('-'.((int) $period - 1).' months')
            : $end->modify('-'.(int) $period.' days');
        $bounds = [$start->format('Y-m-d'), $end->format('Y-m-d')];
        $where = ' FROM intervention i WHERE date_demande>=? AND date_demande<?';
        $unit = $monthly ? '%Y-%m' : '%Y-%m-%d';
        $trend = $this->db->fetchAllKeyValue("SELECT DATE_FORMAT(date_demande,'$unit'), COUNT(*) $where GROUP BY 1", $bounds);
        $states = $this->db->fetchAllKeyValue("SELECT statut, COUNT(*) $where GROUP BY statut ORDER BY 2 DESC", $bounds);
        $categories = $this->db->fetchAllKeyValue('SELECT c.nom, COUNT(*) FROM intervention i JOIN categorie_intervention c ON c.id=i.categorie_id
            WHERE date_demande>=? AND date_demande<? GROUP BY c.nom ORDER BY 2 DESC, c.nom LIMIT 8', $bounds);
        $billing = $this->db->fetchAllKeyValue("SELECT DATE_FORMAT(date_emission,'%Y-%m'), SUM(montant_ttc) FROM facture
            WHERE date_emission>=? AND date_emission<? GROUP BY 1", $bounds);

        $activity = $invoices = [];
        for ($day=$start; $day<$end; $day=$day->modify('+1 day')) {
            $key = $day->format($monthly ? 'Y-m' : 'Y-m-d');
            $month = $day->format('Y-m');
            $activity[$key] = $trend[$key] ?? 0;
            $invoices[$month] = $billing[$month] ?? 0;
        }

        return compact('activity','states','categories','invoices');
    }
}
