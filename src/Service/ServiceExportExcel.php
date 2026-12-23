<?php

namespace App\Service;

use App\Entity\Intervention;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class ServiceExportExcel
{
    /** Nom de la colonne => largeur. */
    private const COLONNES = [
        'Référence' => 16, 'Titre' => 32, 'Description' => 50, 'Catégorie' => 18, 'Équipement' => 32,
        'Priorité' => 12, 'Statut' => 14, 'Demandeur' => 24, 'Département' => 22, 'Intervenant' => 24,
        'Date de demande' => 18, 'Échéance' => 18, 'Début' => 18, 'Fin' => 18, 'Rapport' => 50,
    ];

    /**
     * Écrit les interventions dans un fichier .xlsx temporaire.
     *
     * @param iterable<Intervention> $interventions
     *
     * @return string le chemin du fichier
     */
    public function genererExcel(iterable $interventions): string
    {
        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet()->setTitle('Interventions');

        $colonne = 0;
        foreach (self::COLONNES as $nom => $largeur) {
            $feuille->setCellValue([++$colonne, 1], $nom);
            $feuille->getColumnDimensionByColumn($colonne)->setWidth($largeur);
        }

        $ligne = 1;
        foreach ($interventions as $i) {
            ++$ligne;
            $equipement = $i->getEquipement();
            $valeurs = [
                $i->getReference(), $i->getTitre(), $i->getDescription(), $i->getCategorie()->getLibelle(),
                $equipement ? $equipement->getCodeInventaire().' — '.$equipement->getDesignation() : null,
                $i->getPriorite()->libelle(), $i->getStatut()->libelle(), (string) $i->getDemandeur(),
                $i->getDemandeur()->getDepartement()->getNom(), $i->getIntervenant()?->__toString(),
                $i->getDateDemande(), $i->getDateEcheance(), $i->getDateDebut(), $i->getDateFin(), $i->getRapport(),
            ];
            foreach ($valeurs as $index => $valeur) {
                if (null === $valeur) {
                    continue;
                }
                $cellule = $feuille->getCell([$index + 1, $ligne]);
                if ($valeur instanceof \DateTimeInterface) {
                    $cellule->setValue(Date::PHPToExcel($valeur));
                    $cellule->getStyle()->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
                } else {
                    // Texte explicite : une saisie commençant par « = » ne devient jamais une formule.
                    $cellule->setValueExplicit($valeur, DataType::TYPE_STRING);
                }
            }
        }

        $derniere = Coordinate::stringFromColumnIndex(\count(self::COLONNES));
        $feuille->getStyle("A1:{$derniere}1")->getFont()->setBold(true);
        $feuille->freezePane('A2');
        $feuille->setAutoFilter("A1:{$derniere}{$ligne}");

        $chemin = tempnam(sys_get_temp_dir(), 'export');
        (new Xlsx($classeur))->save($chemin);
        $classeur->disconnectWorksheets();

        return $chemin;
    }
}
