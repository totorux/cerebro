<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\Vpn;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Fichiers des accès VPN (QR code WG GSM, configuration WG PC / OpenVPN) servis par Cerebro avec la connexion de
 * l'interface : plus de mot de passe Apache (CEREBRO_RECUP_*) à saisir pour afficher le QR code.
 * EN: VPN access files served by Cerebro with the interface login (no Apache password prompt anymore).
 */
class VpnFichierTest extends WebTestCase
{
    public function testFichiersServisAvecLaConnexionCerebro(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $vpn = $em->getRepository(Vpn::class)->findOneBy([]);
        if ($vpn === null || $vpn->getIdUtilisateurs() === null) {
            $this->markTestSkipped('Aucune fiche VPN dans la base de test (charger la démonstration).');
        }
        $id = $vpn->getId();
        $login = $vpn->getIdUtilisateurs()->getLogin();
        $dossier = dirname(__DIR__) . '/public/ovpn/';
        @mkdir($dossier, 0775, true);
        $fichiers = [$dossier . 'wggsm_' . $login . '.png' => "\x89PNG-test", $dossier . 'wgpc_' . $login . '.conf' => "[Interface]\n", $dossier . $login . '.ovpn' => "client\n"];
        foreach ($fichiers as $f => $contenu) {
            file_put_contents($f, $contenu);
        }

        try {
            // Sans connexion : page de connexion, pas le fichier / Not logged in: login page, not the file
            $client->request('GET', "/admin/vpn/$id/fichier/qr");
            $this->assertResponseRedirects();

            $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-vpn-fichier'])
                ?? (new Compte())->setIdentifiant('test-vpn-fichier')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
            $em->persist($compte);
            $em->flush();
            $client->loginUser($compte);

            ob_start();
            $client->request('GET', "/admin/vpn/$id/fichier/qr");
            ob_end_clean();
            $this->assertResponseIsSuccessful();
            $this->assertResponseHeaderSame('Content-Type', 'image/png');
            $this->assertStringStartsWith('inline', (string) $client->getResponse()->headers->get('Content-Disposition'));

            ob_start();
            $client->request('GET', "/admin/vpn/$id/fichier/qr?telecharger=1");
            ob_end_clean();
            $this->assertStringContainsString('attachment; filename=wggsm_' . $login . '.png', (string) $client->getResponse()->headers->get('Content-Disposition'));

            ob_start();
            $client->request('GET', "/admin/vpn/$id/fichier/wgpc");
            ob_end_clean();
            $this->assertResponseIsSuccessful();
            $this->assertStringContainsString('wgpc_' . $login . '.conf', (string) $client->getResponse()->headers->get('Content-Disposition'));

            ob_start();
            $client->request('GET', "/admin/vpn/$id/fichier/ovpn");
            ob_end_clean();
            $this->assertResponseIsSuccessful();
            $this->assertStringContainsString($login . '.ovpn', (string) $client->getResponse()->headers->get('Content-Disposition'));

            // Fichier absent / Missing file
            unlink($dossier . 'wgpc_' . $login . '.conf');
            $client->request('GET', "/admin/vpn/$id/fichier/wgpc");
            $this->assertResponseStatusCodeSame(404);

            // La page des accès pointe vers Cerebro, plus vers /ovpn / The access page points to Cerebro, not /ovpn
            $client->request('GET', '/admin/vpn/');
            $this->assertStringNotContainsString('/ovpn/wggsm_', (string) $client->getResponse()->getContent());
        } finally {
            foreach (array_keys($fichiers) as $f) {
                @unlink($f);
            }
        }
    }
}
