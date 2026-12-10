<?php
// src/Twig/AppExtension.php
namespace App\Twig;

use Twig\Attribute\AsTwigFunction;
class AppExtension
{

    private $kernelProjectDir;

    // le constructeur indique que nous avons ici besoin d'un paramètre, le kernelProjectDir.
    // Nous allons passer ce paramètre en le déclarant dans notre fichier config/services.yaml.
    // Il s'agit d'un paramètre par défaut introduit dans Symfony 4.
    public function __construct(string $kernelProjectDir)
    {
        $this->kernelProjectDir = $kernelProjectDir;
    }

    // chemin relatif de notre fichier en paramètre
    #[AsTwigFunction(name: 'assetExists')]
    public function assetExistsFunction(string $fileRelativePath)
    {
        // si le fichier passé en paramètre de la fonction existe, on retourne true,
        // sinon on retourne false.
        return file_exists($this->kernelProjectDir."/public/".$fileRelativePath) ? true : false;
    }
}
