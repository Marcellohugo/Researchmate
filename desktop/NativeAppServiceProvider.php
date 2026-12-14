<?php

declare(strict_types=1);

namespace App\Providers;

use Native\Desktop\Contracts\ProvidesPhpIni;
use Native\Desktop\Facades\Window;

final class NativeAppServiceProvider implements ProvidesPhpIni
{
    public function boot(): void
    {
        Window::open()->title('ResearchMate')->width(1220)->height(820)->minWidth(760)->minHeight(560);
    }

    public function phpIni(): array
    {
        return ['memory_limit' => '512M', 'upload_max_filesize' => '50M', 'post_max_size' => '55M'];
    }
}
