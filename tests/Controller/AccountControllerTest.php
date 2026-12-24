<?php

namespace App\Tests\Controller;

use App\Entity\Account;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class AccountControllerTest extends WebTestCase
{
    private KernelBrowser $client;

    public function setUp(): void
    {
        parent::setUp();

        $this->client = static::createClient();
    }

    public function testAccountCrud(): void
    {
        $this->listAccounts();
        $this->createAccount();
        $this->editAccount();
        $this->deleteAccount();
    }

    public function testAnAliasBelongsToASingleAccount(): void
    {
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        $manager->persist((new Account())->setName('First')->setCurrency('EUR')->setAliases(['N26 MAIN']));
        $second = (new Account())->setName('Second')->setCurrency('EUR')->setAliases(['SECOND']);
        $manager->persist($second);
        $manager->flush();

        $url = sprintf('/account/%s/edit', $second->getId());
        $this->client->request('GET', $url);
        $this->client->submitForm('Save', ['account[aliases][0]' => 'N26 MAIN']);
        $this->assertStringContainsString('The alias "N26 MAIN" is already present for account "First".', $this->client->getCrawler()->filter('.form-panel')->text());

        $this->client->request('GET', $url);
        $this->client->submitForm('Save', ['account[aliases][0]' => 'SECOND ONE']);
        $this->assertResponseRedirects('/account/');
    }

    public function testAnAccountCannotBeClosedBeforeItIsOpened(): void
    {
        $this->client->request('GET', '/account/new');
        $values = ['account[name]' => 'Old account', 'account[currency]' => 'EUR', 'account[openedAt]' => '2024-02-10'];

        $this->client->submitForm('Save', $values + ['account[closedAt]' => '2024-02-09']);
        $this->assertStringContainsString('The closing date cannot be before the opening date.', $this->client->getCrawler()->filter('.form-panel')->text());

        $this->client->submitForm('Save', $values + ['account[closedAt]' => '2024-02-10']);
        $this->assertResponseRedirects('/account/');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.item-title', 'Closed on 10 Feb 2024');
    }

    private function listAccounts(): void
    {
        $this->client->request('GET', '/account/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Accounts');
        $this->assertSelectorTextNotContains('td', 'Account 1');
    }

    private function createAccount(): void
    {
        $this->client->request('GET', '/account/');
        $crawler = $this->client->clickLink('New account');

        $buttonCrawlerNode = $crawler->selectButton('Save');
        $form = $buttonCrawlerNode->form();
        $this->client->submit($form, [
            'account[name]' => 'Account 1',
            'account[currency]' => 'EUR',
            'account[type]' => 'savings',
            'account[startingBalance]' => '120.5',
        ]);

        // Check redirection
        $this->assertResponseRedirects('/account/');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('td', 'Account 1');
        $this->assertAnySelectorTextContains('td', 'Savings');
        $this->assertSelectorTextContains('td.amount', '120.50');
    }

    private function editAccount(): void
    {
        // open account list page
        $crawler = $this->client->request('GET', '/account/');
        $this->assertResponseIsSuccessful();

        // open edit page
        $link = $crawler->filter('td > a')->first()->link();
        $uri = $link->getUri();
        $crawler = $this->client->request('GET', $uri);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Edit this account');

        // Check we have the right account
        $buttonCrawlerNode = $crawler->selectButton('Save');
        $form = $buttonCrawlerNode->form();
        $accountName = $form->getValues()['account[name]'];
        $this->assertEquals('Account 1', $accountName);

        // Edit the account
        $this->client->submit($form, [
            'account[name]' => 'Account edited',
            'account[startingBalance]' => '',
        ]);

        $this->client->submit($form);
        $this->assertResponseRedirects();

        // Ensure the acount is edited
        $crawler = $this->client->followRedirect();
        $this->assertSelectorTextNotContains('td', 'Account 1');
        $this->assertSelectorTextContains('td', 'Account edited');
        $this->assertSelectorTextContains('td.amount', '0.00');
    }

    private function deleteAccount(): void
    {
        // open account list page
        $crawler = $this->client->request('GET', '/account/');
        $this->assertResponseIsSuccessful();

        // open edit page
        $link = $crawler->filter('td > a')->first()->link();
        $uri = $link->getUri();
        $crawler = $this->client->request('GET', $uri);
        $this->assertResponseIsSuccessful();

        // Check we have the right account
        $buttonCrawlerNode = $crawler->selectButton('Save');
        $form = $buttonCrawlerNode->form();
        $accountName = $form->getValues()['account[name]'];
        $this->assertEquals('Account edited', $accountName);

        // Delete the account
        $buttonCrawlerNode = $crawler->selectButton('Delete this account');
        $form = $buttonCrawlerNode->form();
        $this->client->submit($form);
        $this->assertResponseRedirects();

        // Ensure the acount is not in the list
        $crawler = $this->client->followRedirect();
        $this->assertSelectorTextNotContains('td', 'Account edited');
    }
}
