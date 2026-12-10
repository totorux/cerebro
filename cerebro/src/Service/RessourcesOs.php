<?php

namespace App\Service;

use App\Entity\Debs;
use App\Entity\DesktopConf;
use App\Entity\ImprimantesModeles;
use App\Entity\OS;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ressources rattachées à un OS, avant sa suppression :
 *   - configurations de bureau, « attribuées » si au moins un groupe ou un utilisateur les utilise ;
 *   - modèles d'imprimantes, « attribués » s'ils ont au moins une imprimante (rattachée à des bureaux et des postes).
 * Les ressources attribuées sont réattribuées à un autre OS ; les autres partent avec l'OS (ainsi que ses paquets custom).
 *
 * EN: resources linked to an OS before its removal: desktop configurations ("assigned" when used by a group or a user)
 *     and printer models ("assigned" when they have a printer). Assigned resources are moved to another OS; the others
 *     are removed with the OS (as its custom packages).
 */
class RessourcesOs
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @return array{
     *   bureaux: list<array{objet: DesktopConf, nom: string, groupes: int, utilisateurs: int, attribuee: bool}>,
     *   modeles: list<array{objet: ImprimantesModeles, nom: string, pilotes: int, imprimantes: int, bureaux: int, postes: int, attribuee: bool}>,
     *   debs: int, nb_attribuees: int, nb_libres: int}
     */
    public function inventaire(OS $os): array
    {
        $bureaux = $modeles = [];
        foreach ($this->em->getRepository(DesktopConf::class)->findBy(['Os' => $os], ['Name' => 'ASC']) as $d) {
            $groupes = $d->getGroupe()->count();
            $utilisateurs = $d->getUtilisateursDesktops()->count();
            $bureaux[] = ['objet' => $d, 'nom' => (string) $d->getName(), 'groupes' => $groupes, 'utilisateurs' => $utilisateurs, 'attribuee' => $groupes + $utilisateurs > 0];
        }
        foreach ($this->em->getRepository(ImprimantesModeles::class)->findBy(['Os' => $os], ['Nom' => 'ASC']) as $m) {
            $offices = $postes = [];
            foreach ($m->getPrinters() as $p) {
                if ($p->getOffice()) {
                    $offices[$p->getOffice()->getId()] = true;
                }
                foreach ($p->getComputer() as $c) {
                    $postes[$c->getId()] = true;
                }
            }
            $nb = $m->getPrinters()->count();
            $modeles[] = ['objet' => $m, 'nom' => (string) $m->getNom(), 'pilotes' => $m->getImprimantesPilotes()->count(),
                'imprimantes' => $nb, 'bureaux' => count($offices), 'postes' => count($postes), 'attribuee' => $nb > 0];
        }
        $attribuees = count(array_filter($bureaux, fn ($b) => $b['attribuee'])) + count(array_filter($modeles, fn ($m) => $m['attribuee']));

        return [
            'bureaux' => $bureaux,
            'modeles' => $modeles,
            'debs' => count($this->em->getRepository(Debs::class)->findBy(['System' => $os])),
            'nb_attribuees' => $attribuees,
            'nb_libres' => count($bureaux) + count($modeles) - $attribuees,
        ];
    }

    /**
     * Noms déjà présents dans l'OS cible (les deux ressources sont gardées : à fusionner ensuite)
     * EN: names already present in the target OS (both resources are kept: to be merged afterwards)
     * @return list<string>
     */
    public function homonymes(OS $os, OS $cible): array
    {
        $inv = $this->inventaire($os);
        $dejaBureaux = array_map(fn ($d) => mb_strtolower((string) $d->getName()), $this->em->getRepository(DesktopConf::class)->findBy(['Os' => $cible]));
        $dejaModeles = array_map(fn ($m) => mb_strtolower((string) $m->getNom()), $this->em->getRepository(ImprimantesModeles::class)->findBy(['Os' => $cible]));
        $homonymes = [];
        foreach ($inv['bureaux'] as $b) {
            if ($b['attribuee'] && in_array(mb_strtolower($b['nom']), $dejaBureaux, true)) {
                $homonymes[] = $b['nom'];
            }
        }
        foreach ($inv['modeles'] as $m) {
            if ($m['attribuee'] && in_array(mb_strtolower($m['nom']), $dejaModeles, true)) {
                $homonymes[] = $m['nom'];
            }
        }

        return $homonymes;
    }

    /**
     * Réattribue les ressources attribuées à $cible et supprime les autres (sans flush de l'OS lui-même).
     * EN: moves the assigned resources to $cible and removes the others (the OS itself is not flushed here).
     * @return array{bureaux: list<string>, modeles: list<string>, supprimees: int}
     */
    public function reattribuer(OS $os, ?OS $cible): array
    {
        $inv = $this->inventaire($os);
        if ($inv['nb_attribuees'] > 0 && ($cible === null || $cible->getId() === $os->getId())) {
            throw new \InvalidArgumentException('OS cible manquant ou identique');
        }
        $resultat = ['bureaux' => [], 'modeles' => [], 'supprimees' => 0];
        foreach ($inv['bureaux'] as $b) {
            if ($b['attribuee']) {
                $os->removeDesktopConf($b['objet']);
                $b['objet']->setOs($cible);
                $resultat['bureaux'][] = $b['nom'];
            } else {
                $this->em->remove($b['objet']);
                $resultat['supprimees']++;
            }
        }
        foreach ($inv['modeles'] as $m) {
            if ($m['attribuee']) {
                $m['objet']->setOs($cible);
                $resultat['modeles'][] = $m['nom'];
            } else {
                $this->em->remove($m['objet']);
                $resultat['supprimees']++;
            }
        }
        $this->em->flush();
        // Collections de l'OS rechargées : la suppression en cascade ne doit plus voir les modèles réattribués
        // EN: OS collections reloaded: the cascade removal must not see the moved models anymore
        $this->em->refresh($os);

        return $resultat;
    }
}
