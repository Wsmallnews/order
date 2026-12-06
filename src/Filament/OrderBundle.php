<?php

namespace Wsmallnews\Order\Filament;

use Wsmallnews\Order\Filament\Resources\Orders\OrderResource;
use Wsmallnews\Support\Filament\Resources\ResourceBundle;

/**
 * Panel components of the order package, registered as one unit by the site-owning plugin.
 * The package owns no site and registers nothing by itself.
 */
final class OrderBundle extends ResourceBundle
{
    public static function make(): static
    {
        return parent::make()
            ->resources([
                OrderResource::class,
            ]);
    }
}
