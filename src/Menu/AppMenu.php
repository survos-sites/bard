<?php

declare(strict_types=1);

namespace App\Menu;

use Survos\TablerBundle\Event\MenuEvent;
use Survos\TablerBundle\Menu\MenuBuilderTrait;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

final class AppMenu
{
    use MenuBuilderTrait;

    #[AsEventListener(event: MenuEvent::NAVBAR_MENU)]
    public function navbar(MenuEvent $event): void
    {
        $this->add($event->getMenu(), 'work_index', label: 'Works', icon: 'tabler:books');
        $this->add($event->getMenu(), 'character_index', label: 'Search characters', icon: 'tabler:masks-theater');
        $this->add($event->getMenu(), 'bard_about', label: 'About', icon: 'tabler:info-circle');
    }
}
