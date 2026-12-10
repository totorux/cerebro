<?php

namespace App\Service;

use App\Entity\OfficePlace;
use App\Entity\Ordinateur;
use App\Entity\Printer;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Postes qui reçoivent une imprimante, selon la même règle que /visu/imp (configuration des postes) :
 * affectation directe au poste, ou poste du lieu de l'imprimante, sauf si ce lieu est « EnAttente ».
 * EN: computers that receive a printer, with the same rule as /visu/imp: direct assignment, or computer of the
 *     printer's location, unless that location is "EnAttente".
 */
class AffectationImprimante
{
    private ?int $idBureauEnAttente = null;
    private bool $bureauCherche = false;

    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    /** Le lieu de l'imprimante transmet-il l'imprimante à ses postes ? / Does the location pass the printer on? */
    public function lieuTransmet(Printer $printer): bool
    {
        $lieu = $printer->getOffice();

        return $lieu !== null && $lieu->getId() !== $this->idBureauEnAttente();
    }

    /**
     * Détail pour une imprimante : postes affectés directement, postes du lieu, nombre de postes distincts
     * EN: detail for a printer: directly assigned computers, location computers, number of distinct computers
     *
     * @return array{directs: list<Ordinateur>, lieu: list<Ordinateur>, lieu_seul: list<Ordinateur>, total: int, lieu_transmet: bool}
     */
    public function pour(Printer $printer): array
    {
        $directs = [];
        foreach ($printer->getComputer() as $o) {
            $directs[$o->getId()] = $o;
        }
        $lieu = [];
        $transmet = $this->lieuTransmet($printer);
        if ($transmet) {
            foreach ($printer->getOffice()->getOrdinateurs() as $o) {
                $lieu[$o->getId()] = $o;
            }
        }
        $tri = static fn (Ordinateur $a, Ordinateur $b) => strnatcasecmp((string) $a->getNom(), (string) $b->getNom());
        $lieuSeul = array_diff_key($lieu, $directs);
        foreach ([&$directs, &$lieu, &$lieuSeul] as &$liste) {
            uasort($liste, $tri);
            $liste = array_values($liste);
        }
        unset($liste);

        return [
            'directs' => $directs,
            'lieu' => $lieu,
            'lieu_seul' => $lieuSeul,
            'total' => count($directs) + count($lieuSeul),
            'lieu_transmet' => $transmet,
        ];
    }

    /**
     * Nombres par imprimante pour la liste : directs, par le lieu, total distinct
     * EN: counts per printer for the list
     *
     * @param iterable<Printer> $printers
     * @return array<int, array{directs: int, lieu: int, total: int}>
     */
    public function nombres(iterable $printers): array
    {
        $resultat = [];
        foreach ($printers as $p) {
            $d = $this->pour($p);
            $resultat[$p->getId()] = ['directs' => count($d['directs']), 'lieu' => count($d['lieu']), 'total' => $d['total']];
        }

        return $resultat;
    }

    private function idBureauEnAttente(): ?int
    {
        if (!$this->bureauCherche) {
            $bureau = $this->managerRegistry->getRepository(OfficePlace::class)->findOneBy(['Name' => 'EnAttente']);
            $this->idBureauEnAttente = $bureau?->getId();
            $this->bureauCherche = true;
        }

        return $this->idBureauEnAttente;
    }
}
