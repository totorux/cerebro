<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Doctrine\Persistence\ManagerRegistry;
use App\Entity\DesktopConf;
use App\Form\DesktopConfType;
use App\Form\DesktopConfTypeEdit;
use App\Repository\DesktopConfRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[Route(path: '/admin/desktop/conf')]
class DesktopConfController extends AbstractController
{
    public function __construct(private readonly ManagerRegistry $managerRegistry)
    {
    }

    #[Route(path: '/', name: 'app_desktop_conf_index', methods: ['GET'])]
    public function index(DesktopConfRepository $desktopConfRepository): Response
    {
        return $this->render('desktop_conf/index.html.twig', [
            'desktop_confs' => $desktopConfRepository->findAll(),
        ]);
    }

    #[Route(path: '/new', name: 'app_desktop_conf_new', methods: ['GET', 'POST'])]
    public function new(Request $request, DesktopConfRepository $desktopConfRepository): Response
    {
        $desktopConf = new DesktopConf();
        $form = $this->createForm(DesktopConfType::class, $desktopConf);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {

          $file = $form->get('Script')->getData();
          $fileName = $file->getClientOriginalName();
          try {
              $file->move(
                  $this->getParameter('desktop_directory'),
                  $fileName
              );
          } catch (FileException $e) {
          }

          $entityManager = $this->managerRegistry->getManager();
          $desktopConf->setScript($fileName);
          $entityManager->persist($desktopConf);
          $entityManager->flush();

          return $this->redirectToRoute('app_desktop_conf_index');


        }

        return $this->render('desktop_conf/new.html.twig', [
            'desktop_conf' => $desktopConf,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_desktop_conf_show', methods: ['GET'])]
    public function show(DesktopConf $desktopConf): Response
    {
        return $this->render('desktop_conf/show.html.twig', [
            'desktop_conf' => $desktopConf,
        ]);
    }

    #[Route(path: '/{id}/edit', name: 'app_desktop_conf_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, DesktopConf $desktopConf, DesktopConfRepository $desktopConfRepository): Response
    {
        $desk_filename = $desktopConf->getScript();
        $form = $this->createForm(DesktopConfTypeEdit::class, $desktopConf);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
          /** @var UploadedFile $uploadedFile */
          $uploadedFile = $form['Script']->getData();
          if ($uploadedFile) {
            $destination = $this->getParameter('desktop_directory');
            $originalFilename = pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME);
            $newFilename = (new AsciiSlugger())->slug($originalFilename)->lower().".sh";
            $uploadedFile->move(
              $destination,
              $newFilename
            );
            $desktopConf->setScript($newFilename);
          }
          $this->managerRegistry->getManager()->flush();

          return $this->redirectToRoute('app_desktop_conf_index');

        }

        return $this->render('desktop_conf/edit.html.twig', [
            'desktop_conf' => $desktopConf,
            'form' => $form->createView(),
        ]);
    }

    #[Route(path: '/{id}', name: 'app_desktop_conf_delete', methods: ['POST'])]
    public function delete(Request $request, DesktopConf $desktopConf, DesktopConfRepository $desktopConfRepository): Response
    {
        if ($this->isCsrfTokenValid('delete'.$desktopConf->getId(), $request->request->get('_token'))) {
            $desktopConfRepository->remove($desktopConf);
        }

        return $this->redirectToRoute('app_desktop_conf_index', [], Response::HTTP_SEE_OTHER);
    }
}
