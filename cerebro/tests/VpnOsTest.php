<?php

namespace App\Tests;

use App\Entity\Compte;
use App\Entity\Vpn;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Fenêtre « Adresse IP manquante » : le système d'exploitation n'est demandé (et exigé) que pour OpenVPN,
 * pas pour WireGuard (WG-PC, WG-GSM).
 * EN: "Missing IP address" window: the operating system is asked (and required) for OpenVPN only, not WireGuard.
 */
class VpnOsTest extends WebTestCase
{
    public function testOsSeulementPourOpenVpn(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $vpn = $em->getRepository(Vpn::class)->findOneBy([]);
        if ($vpn === null || $vpn->getIdUtilisateurs() === null) {
            $this->markTestSkipped('Aucune fiche VPN dans la base de test.');
        }
        $id = $vpn->getId();
        $compte = $em->getRepository(Compte::class)->findOneBy(['identifiant' => 'test-vpn-os'])
            ?? (new Compte())->setIdentifiant('test-vpn-os')->setSource(Compte::SOURCE_LOCAL)->setSuperAdmin(true);
        $em->persist($compte);
        $em->flush();
        $client->loginUser($compte);

        // OpenVPN sans OS : refusé / OpenVPN without OS: rejected
        $client->request('POST', "/admin/vpn/$id/maj_vpn_ip", ['ip_manuelle' => '10.250.250.250', 'os_manuel' => ''], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
        $this->assertSame('os_invalide', json_decode((string) $client->getResponse()->getContent(), true)['status'] ?? null);

        // WireGuard sans OS : pas de refus pour l'OS / WireGuard without OS: no OS rejection
        foreach (['maj_wg_pc_ip', 'maj_wg_gsm_ip'] as $route) {
            $client->request('POST', "/admin/vpn/$id/$route", ['ip_manuelle' => '10.250.250.251', 'os_manuel' => ''], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);
            $this->assertNotSame('os_invalide', json_decode((string) $client->getResponse()->getContent(), true)['status'] ?? null, $route);
        }
    }
}
