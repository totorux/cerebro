<?php

namespace App\Controller;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use App\Repository\OrdinateurRepository;
use App\Repository\LogRepository;
use App\Repository\GestionsRepRepository;
use App\Repository\ContactHoraireRepository;

class AccueilController extends AbstractController
{
    #[Route(path: '/', name: 'accueil')]
    public function index(OrdinateurRepository $ordinateurRepository, LogRepository $logRepository, GestionsRepRepository $gestionsRepRepository, ContactHoraireRepository $contactHoraireRepository)
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();
        return $this->render('accueil/index.html.twig', [
            'controller_name' => 'AccueilController',
            'userinfo' => $user,
            'derniers_contacts' => $this->derniersContacts($ordinateurRepository),
            'contacts_horaires' => $this->contactsHoraires($contactHoraireRepository),
            'mises_a_jour' => $this->misesAJourSemaine($ordinateurRepository),
            'dernieres_actions' => $logRepository->findBy([], ['Date' => 'DESC', 'id' => 'DESC'], 5),
            'depots' => $gestionsRepRepository->findBy([], ['System' => 'ASC', 'id' => 'ASC']),
        ]);
    }
    #[Route(path: '/admin', name: 'admin')]
    public function admin(OrdinateurRepository $ordinateurRepository, LogRepository $logRepository, GestionsRepRepository $gestionsRepRepository, ContactHoraireRepository $contactHoraireRepository)
    {
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $user = $this->getUser();
        return $this->render('accueil/index.html.twig', [
            'controller_name' => 'AccueilController',
            'userinfo' => $user,
            'derniers_contacts' => $this->derniersContacts($ordinateurRepository),
            'contacts_horaires' => $this->contactsHoraires($contactHoraireRepository),
            'mises_a_jour' => $this->misesAJourSemaine($ordinateurRepository),
            'dernieres_actions' => $logRepository->findBy([], ['Date' => 'DESC', 'id' => 'DESC'], 5),
            'depots' => $gestionsRepRepository->findBy([], ['System' => 'ASC', 'id' => 'ASC']),
        ]);
    }

    /**
     * Contacts des postes aujourd'hui, heure par heure, pour le graphique de l'accueil.
     */
    private function contactsHoraires(ContactHoraireRepository $contactHoraireRepository): array
    {
        $heures = $contactHoraireRepository->parHeure();
        $courante = (int) (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('G');
        $max = max($heures);

        return [
            'heures' => $heures,
            'courante' => $courante,
            'max' => $max,
            'pic' => $max > 0 ? array_search($max, $heures, true) : null,
            'total' => array_sum($heures),
        ];
    }

    /**
     * Postes ayant notifié leur mise à jour (/visu/upgrade, champ LastupgradeDate) sur les 7 derniers jours
     * (aujourd'hui compris), rapportés aux postes actifs (contact ou mise à jour sur la même période),
     * et répartition par jour pour le graphique de l'accueil.
     * EN: computers that reported their update over the last 7 days (today included), out of the computers active
     *     over that period, and the per-day breakdown for the dashboard chart.
     */
    private function misesAJourSemaine(OrdinateurRepository $ordinateurRepository): array
    {
        $paris = new \DateTimeZone('Europe/Paris');
        $aujourdhui = new \DateTimeImmutable('today', $paris);
        $depuis = $aujourdhui->modify('-6 days');

        $jours = [];
        for ($i = 0; $i < 7; $i++) {
            $jour = $depuis->modify("+$i days");
            $jours[$jour->format('Y-m-d')] = ['date' => $jour, 'semaine' => (int) $jour->format('N'), 'nb' => 0];
        }
        $dates = $ordinateurRepository->createQueryBuilder('o')
            ->select('o.LastupgradeDate AS maj')
            ->where('o.LastupgradeDate >= :depuis')
            ->setParameter('depuis', \DateTime::createFromImmutable($depuis))
            ->getQuery()
            ->getScalarResult();
        foreach ($dates as $ligne) {
            $cle = substr((string) $ligne['maj'], 0, 10);
            if (isset($jours[$cle])) {
                $jours[$cle]['nb']++;
            }
        }
        $actifs = (int) $ordinateurRepository->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->where('o.ContactDate >= :depuis OR o.LastupgradeDate >= :depuis')
            ->setParameter('depuis', \DateTime::createFromImmutable($depuis))
            ->getQuery()
            ->getSingleScalarResult();

        $nombres = array_column($jours, 'nb');
        $faites = array_sum($nombres);
        $max = max($nombres);
        $pic = null;
        foreach ($jours as $jour) {
            if ($max > 0 && $jour['nb'] === $max) {
                $pic = $jour;
                break;
            }
        }

        return [
            'faites' => $faites,
            'actifs' => $actifs,
            'pourcentage' => $actifs > 0 ? (int) round($faites / $actifs * 100) : 0,
            'jours' => array_values($jours),
            'max' => $max,
            'pic' => $pic,
        ];
    }

    /**
     * Les 10 postes qui ont contacté le serveur le plus récemment.
     */
    private function derniersContacts(OrdinateurRepository $ordinateurRepository): array
    {
        return $ordinateurRepository->createQueryBuilder('o')
            ->where('o.ContactDate IS NOT NULL')
            ->orderBy('o.ContactDate', 'DESC')
            ->setMaxResults(10)
            ->getQuery()
            ->getResult();
    }
}
