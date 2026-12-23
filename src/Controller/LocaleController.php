<?php

namespace App\Controller;

use App\Services\LocaleSubscriber;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LocaleController extends AbstractController
{
    #[Route('/language/{locale}', name: 'set_locale', methods: ['GET'])]
    public function setLocale(string $locale, Request $request): Response
    {
        if (!isset(LocaleSubscriber::LOCALES[$locale])) {
            throw $this->createNotFoundException();
        }

        $response = $this->redirect($request->headers->get('referer') ?? $this->generateUrl('transaction_index'));
        $response->headers->setCookie(Cookie::create(LocaleSubscriber::COOKIE, $locale, '+1 year'));

        return $response;
    }
}
