<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\GestionsRep;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DefaultConfController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }
    public function import_repo($repo, $action)
    {
      $repo_GestionsRep = $this->managerRegistry->getRepository(GestionsRep::class);
      $entityManager = $this->managerRegistry->getManager();
      $idrep = $repo_GestionsRep->findOneBy(array('Action' => $action));
      if ( empty($idrep) ){
        $GestionsRep = new GestionsRep();
        $GestionsRep = $GestionsRep->setRepo($repo);
        $GestionsRep = $GestionsRep->setAction($action);
        $GestionsRep = $GestionsRep->setStatus(0);
        $GestionsRep = $GestionsRep->setMaj(0);
        $GestionsRep = $GestionsRep->setDate(new \DateTime());
        $entityManager->persist($GestionsRep);
      }
      $entityManager->flush();
    }
    #[Route(path: '/admin/default/conf', name: 'app_default_conf')]
    public function index(): Response
    {


        $this->import_repo('Mise à jour testing', 'update_testing');
        $this->import_repo('Mise à jour stable', 'update_stable');
        $this->import_repo('Mise à jour testing custom', 'update_testing_custom');
        $this->import_repo('Mise à jour stable custom', 'update_stable_custom');
        return $this->render('default_conf/index.html.twig', [
            'controller_name' => 'DefaultConfController',
        ]);
    }
}
