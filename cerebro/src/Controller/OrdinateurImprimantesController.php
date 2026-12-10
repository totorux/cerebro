<?php

namespace App\Controller;

use App\Repository\OrdinateurRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route; // Pour Log
#[Route(path: '/admin/ordinateur-imprimantes')]
class OrdinateurImprimantesController extends AbstractController
{
    #[Route(path: '/', name: 'ordinateur_imprimantes_index', methods: ['GET'])]
    public function index(OrdinateurRepository $OrdinateurRepository): Response
    {
        $ordinateurs = $OrdinateurRepository->createQueryBuilder('o')
            ->leftJoin('o.Office', 'off')   // pré-chargement du bureau (ManyToOne, ne duplique pas les lignes)
            ->addSelect('off')
            ->orderBy('o.numS', 'ASC')
            ->getQuery()
            ->getResult();
        // NB : on ne filtre plus sur o.printers, afin de conserver dans la liste
        // les ordinateurs qui n'ont pas d'imprimante affectée individuellement
        // mais qui en héritent une via leur OfficePlace (voir le twig).
        return $this->render('ordinateur_imprimantes/index.html.twig', [
            'ordinateurs' => $ordinateurs
        ]);
    }
}
