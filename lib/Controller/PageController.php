<?php

declare(strict_types=1);

namespace OCA\CookNest\Controller;

use OCA\CookNest\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Util;

final class PageController extends Controller {
    public function __construct(IRequest $request, private IURLGenerator $urlGenerator) {
        parent::__construct(Application::APP_ID, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    #[FrontpageRoute(verb: 'GET', url: '/')]
    public function index(): TemplateResponse {
        Util::addHeader('link', ['rel' => 'manifest', 'href' => $this->urlGenerator->linkToRoute('cooknest.manifest.index')]);
        Util::addHeader('meta', ['name' => 'theme-color', 'content' => '#c8553d']);
        $response = new TemplateResponse(Application::APP_ID, 'index');
        // Import previews and web search results show recipe photos from the source site.
        $policy = new ContentSecurityPolicy();
        $policy->addAllowedImageDomain('https:');
        $response->setContentSecurityPolicy($policy);
        return $response;
    }
}
