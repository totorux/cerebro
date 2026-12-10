<?php

namespace App\Twig;

use App\Service\AutoUpdatePlanning;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/** Libellé d'un jour au format cron (« 1-5 » -> « lundi à vendredi ») / Label of a cron day */
class AutoUpdateExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [new TwigFilter('auto_update_jour', fn (?string $j) => $j === null ? '' : AutoUpdatePlanning::libelleJour($j))];
    }
}
