<?php

namespace App\Controller;

use Doctrine\Persistence\ManagerRegistry;
use App\Entity\Debs;
use App\Entity\OS;
use App\Entity\GestionsRep;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class UploadController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }
    #[Route(path: '/upload/debs', name: 'app_upload_debs')]
    public function upload_debs(Request $request): Response
    {
        $deb_name = $request->query->get('deb_name');
        $deb_version = $request->query->get('deb_version');
        $deb_arch = $request->query->get('deb_arch');
        $dist = $request->query->get('dist');
        $fileName = $request->query->get('filename');
        $reposys = $this->managerRegistry->getRepository(OS::class);
        $system_id = $reposys->findOneBy(array('System' => $dist));
        $repo_debs = $this->managerRegistry->getRepository(Debs::class);
        $chk = $repo_debs->findOneBy(array('Name' => $deb_name, 'Version' => $deb_version, 'System' => $system_id, 'File' => $fileName ));
        if ( ! $chk ) {
          $entityManager = $this->managerRegistry->getManager();
          $deb = new Debs();
          $deb->setDate(new \DateTime());
          $deb->setName($deb_name);
          $deb->setVersion($deb_version);
          $deb->setFile($fileName);
          $deb->setSystem($system_id);
          $entityManager->persist($deb);
          $entityManager->flush();


          $repo = $this->managerRegistry->getRepository(GestionsRep::class);
          $iddepostat = $repo->findOneBy(array('Action' => "update_testing_custom", 'System' => $system_id));
          $maj = 1;
          $status = 1;
          $entityManager = $this->managerRegistry->getManager();
          $updatedepotstatus = $entityManager->getRepository(GestionsRep::class)->find($iddepostat);
          $updatedepotstatus->setStatus($status);
          $updatedepotstatus->setMaj($maj);
          $entityManager->flush();

        }
        return $this->render('upload/debs.html.twig', [
          'deb_name' => $deb_name,
          'deb_version' => "$deb_version",
          'deb_arch' => "$deb_arch",
          'dist' => "$system_id",
          'filename' => "$fileName",
        ]);
    }
}
