<?php
declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Environment;

class WidgetAge18CookieSubscriber implements EventSubscriberInterface
{
    private const string COOKIE_NAME = 'widget_age18_access_confirmed';

    public function __construct(
        private readonly Environment $twig
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 10],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $isConfirmed = $request->cookies->has(self::COOKIE_NAME);

        // Если куки нет или срок истёк — передаём true для показа виджета
        $this->twig->addGlobal('show_entry_widget', !$isConfirmed);
    }
}
