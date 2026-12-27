<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Navigation;
use App\Core\Response;
use App\Core\View;

/** Henüz geliştirilmemiş bölümler. */
final class SectionController
{
    public function show(string $path): Response
    {
        [$name, $icon] = Navigation::MENU[$path];
        [$phase, $text] = Navigation::PLANNED[$path];
        return Response::html(View::render('planned', [
            'title' => $name, 'active' => $path, 'icon' => $icon, 'phase' => $phase, 'text' => $text,
        ]));
    }
}
