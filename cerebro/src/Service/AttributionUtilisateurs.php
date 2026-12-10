<?php

namespace App\Service;

use App\Entity\Applications;
use App\Entity\Partages;
use App\Entity\ServeursTSE;
use App\Entity\Services;
use App\Entity\Utilisateurs;
use App\Entity\UtilisateursApplications;
use App\Entity\UtilisateursPartages;
use App\Entity\UtilisateursTse;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Utilisateurs qui reçoivent un partage, une application ou un serveur TSE, avec la même règle que /visu
 * (configuration des postes) : attribution directe à l'utilisateur, ou membre d'un service de la ressource,
 * sauf le service « EnAttente » dont les ressources ne sont jamais héritées.
 * Attribue et retire aussi une ressource à un utilisateur (ligne Utilisateurs* créée si besoin).
 *
 * EN: users that receive a share, an application or a TSE server, with the same rule as /visu: direct
 *     assignment, or member of one of the resource's services, except the "EnAttente" service.
 *     Also assigns / removes a resource for a user (the Utilisateurs* row is created when missing).
 */
class AttributionUtilisateurs
{
    private ?int $idServiceEnAttente = null;
    private bool $serviceCherche = false;
    /** @var array<int, list<Utilisateurs>> membres par service / members per service */
    private array $membres = [];

    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    /**
     * Détail pour une ressource / detail for a resource
     *
     * @return array{directs: list<Utilisateurs>, services: list<Services>, transmis: list<Services>, groupe: list<Utilisateurs>, groupe_seul: list<Utilisateurs>, par_service: list<array{utilisateur: Utilisateurs, services: list<string>, direct: bool}>, total: int, en_attente: bool}
     */
    public function pour(Partages|Applications|ServeursTSE $ressource): array
    {
        $directs = $this->directs($ressource);
        $services = $this->services($ressource);
        $transmis = array_values(array_filter($services, fn (Services $s) => $s->getId() !== $this->idServiceEnAttente()));

        $groupe = [];
        $servicesDe = [];   // services par lesquels chaque utilisateur la reçoit / services through which each user gets it
        foreach ($transmis as $service) {
            foreach ($this->membres($service) as $u) {
                $groupe[$u->getId()] = $u;
                $servicesDe[$u->getId()][] = $service->getNom();
            }
        }
        $idsDirects = array_flip(array_map(fn (Utilisateurs $u) => $u->getId(), $directs));
        $groupeSeul = array_filter($groupe, fn (Utilisateurs $u) => !isset($idsDirects[$u->getId()]));

        $tri = fn (Utilisateurs $a, Utilisateurs $b) => strnatcasecmp((string) $a->getLogin(), (string) $b->getLogin());
        $groupe = array_values($groupe);
        $groupeSeul = array_values($groupeSeul);
        usort($directs, $tri);
        usort($groupe, $tri);
        usort($groupeSeul, $tri);

        // Personnes qui la reçoivent par leur(s) service(s), avec ces services / people who get it via their service(s)
        $parService = array_map(fn (Utilisateurs $u) => [
            'utilisateur' => $u,
            'services' => $servicesDe[$u->getId()],
            'direct' => isset($idsDirects[$u->getId()]),
        ], $groupe);

        return [
            'directs' => $directs,
            'services' => $services,
            'transmis' => $transmis,
            'groupe' => $groupe,
            'groupe_seul' => $groupeSeul,
            'par_service' => $parService,
            'total' => count($directs) + count($groupeSeul),
            'en_attente' => count($transmis) < count($services),
        ];
    }

    /**
     * Nombres pour une liste de ressources / counts for a list of resources
     *
     * @param iterable<Partages|Applications|ServeursTSE> $ressources
     *
     * @return array<int, array{directs: int, groupe: int, total: int, en_attente: bool}>
     */
    public function nombres(iterable $ressources): array
    {
        $nombres = [];
        foreach ($ressources as $ressource) {
            $d = $this->pour($ressource);
            $nombres[$ressource->getId()] = [
                'directs' => count($d['directs']),
                'groupe' => count($d['groupe']),
                'total' => $d['total'],
                'en_attente' => $d['en_attente'],
            ];
        }

        return $nombres;
    }

    /** @return list<Utilisateurs> utilisateurs attribués directement / directly assigned users */
    public function directs(Partages|Applications|ServeursTSE $ressource): array
    {
        $liens = match (true) {
            $ressource instanceof Partages => $ressource->getUtilisateursPartages(),
            $ressource instanceof Applications => $ressource->getUtilisateursApplications(),
            $ressource instanceof ServeursTSE => $ressource->getUtilisateursTses(),
        };
        $utilisateurs = [];
        foreach ($liens as $lien) {
            $u = $lien instanceof UtilisateursTse ? $lien->getUtilisateurs() : $lien->getUtilisateur();
            if ($u !== null) {
                $utilisateurs[$u->getId()] = $u;
            }
        }

        return array_values($utilisateurs);
    }

    /** @return list<Services> services de la ressource / resource services */
    public function services(Partages|Applications|ServeursTSE $ressource): array
    {
        return match (true) {
            $ressource instanceof Partages => array_values(array_filter([$ressource->getIdService()])),
            $ressource instanceof Applications => array_values($ressource->getIdServices()->toArray()),
            $ressource instanceof ServeursTSE => array_values($ressource->getGroupe()->toArray()),
        };
    }

    /** Attribue directement la ressource à l'utilisateur / assigns the resource directly to the user */
    public function attribuer(Partages|Applications|ServeursTSE $ressource, Utilisateurs $utilisateur): void
    {
        $em = $this->managerRegistry->getManager();
        if ($ressource instanceof Partages) {
            $lien = $utilisateur->getUtilisateursPartages();
            if ($lien === null) {
                $lien = new UtilisateursPartages();
                $utilisateur->setUtilisateursPartages($lien);
                $em->persist($lien);
            }
            $lien->addPartage($ressource);
            $ressource->addUtilisateursPartage($lien);
        } elseif ($ressource instanceof Applications) {
            $lien = $utilisateur->getUtilisateursApplications();
            if ($lien === null) {
                $lien = new UtilisateursApplications();
                $utilisateur->setUtilisateursApplications($lien);
                $em->persist($lien);
            }
            $lien->addApplication($ressource);
            $ressource->addUtilisateursApplication($lien);
        } else {
            $lien = $utilisateur->getUtilisateursTse();
            if ($lien === null) {
                $lien = new UtilisateursTse();
                $utilisateur->setUtilisateursTse($lien);
                $em->persist($lien);
            }
            $lien->addTse($ressource);
            $ressource->addUtilisateursTse($lien);
        }
    }

    /** Retire l'attribution directe (l'utilisateur n'est pas touché) / removes the direct assignment (the user is kept) */
    public function retirer(Partages|Applications|ServeursTSE $ressource, Utilisateurs $utilisateur): void
    {
        if ($ressource instanceof Partages && ($lien = $utilisateur->getUtilisateursPartages())) {
            $lien->removePartage($ressource);
            $ressource->removeUtilisateursPartage($lien);
        } elseif ($ressource instanceof Applications && ($lien = $utilisateur->getUtilisateursApplications())) {
            $lien->removeApplication($ressource);
            $ressource->removeUtilisateursApplication($lien);
        } elseif ($ressource instanceof ServeursTSE && ($lien = $utilisateur->getUtilisateursTse())) {
            $lien->removeTse($ressource);
            $ressource->removeUtilisateursTse($lien);
        }
    }

    /** @return list<Utilisateurs> */
    private function membres(Services $service): array
    {
        return $this->membres[$service->getId()] ??= array_values($service->getUtilisateurs()->toArray());
    }

    private function idServiceEnAttente(): ?int
    {
        if (!$this->serviceCherche) {
            $this->serviceCherche = true;
            $this->idServiceEnAttente = $this->managerRegistry->getRepository(Services::class)
                ->findOneBy(['Nom' => 'EnAttente'])?->getId();
        }

        return $this->idServiceEnAttente;
    }
}
