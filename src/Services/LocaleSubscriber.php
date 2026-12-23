<?php

namespace App\Services;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Applies the language picked in the menu. Without one, the language is the LOCALE of the environment.
 */
class LocaleSubscriber implements EventSubscriberInterface
{
    public const COOKIE = 'locale';
    public const LOCALES = ['fr' => 'Français', 'en' => 'English'];

    public static function getSubscribedEvents(): array
    {
        // Before the translator reads the locale of the request (priority 15)
        return [KernelEvents::REQUEST => ['onKernelRequest', 20]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $locale = $event->getRequest()->cookies->getString(self::COOKIE);

        if (isset(self::LOCALES[$locale])) {
            $event->getRequest()->setLocale($locale);
        }
    }
}
