<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IURLGenerator;

final class ManifestController extends Controller {
    public function __construct(IRequest $request, private IURLGenerator $urlGenerator) {
        parent::__construct(Application::APP_ID, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[FrontpageRoute(verb: 'GET', url: '/manifest.webmanifest')]
    public function index(): JSONResponse {
        $response = new JSONResponse([
            'id' => 'cooknest',
            'name' => 'CookNest',
            'short_name' => 'CookNest',
            'description' => 'Rezepte, Wochenplan und Einkaufsliste',
            'start_url' => $this->urlGenerator->linkToRoute('cooknest.page.index'),
            'scope' => $this->urlGenerator->linkToRoute('cooknest.page.index'),
            'display' => 'standalone',
            'background_color' => '#fbf7f2',
            'theme_color' => '#c8553d',
            'icons' => [
                ['src' => $this->urlGenerator->linkTo(Application::APP_ID, 'img/app-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
                ['src' => $this->urlGenerator->linkTo(Application::APP_ID, 'img/app-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ],
        ]);
        $response->setHeaders(['Content-Type' => 'application/manifest+json']);
        return $response;
    }
}
