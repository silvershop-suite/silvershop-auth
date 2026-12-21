<?php

declare(strict_types=1);

namespace SilverShop\Auth\Control;

use SilverShop\Auth\AuthConfig;
use SilverShop\Auth\Form\RegisterForm;
use SilverShop\Checkout\Checkout;
use SilverShop\Page\AccountPage;
use SilverStripe\CMS\Controllers\ModelAsController;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\Security\Security;

/**
 * Standalone customer create-account page at `/register` (segment configurable via
 * {@link AuthConfig::$register_url_segment}, routed in {@link \SilverShop\Auth\Extension\DirectorExtension}).
 *
 * Renders with the same holder-Page technique {@link Security} uses, so the form appears inside the
 * storefront theme's Page.ss shell (templates `['SilverShop\Auth\Register', 'Page']` → the theme's
 * `templates/SilverShop/Auth/Layout/Register.ss`). The same {@link RegisterForm} is what the login
 * page shows in its second panel, so a failed submit restores onto whichever page it came from.
 */
class RegisterController extends Controller
{
    private static array $allowed_actions = [
        'index',
        'RegisterForm',
    ];

    /**
     * The address of the page, without slashes around it.
     */
    public static function segment(): string
    {
        return trim((string) AuthConfig::config()->get('register_url_segment'), '/') ?: 'register';
    }

    public function Link($action = null)
    {
        return Controller::join_links(self::segment(), $action, '/');
    }

    /**
     * The create-account page.
     *
     * @return DBHTMLText|\SilverStripe\Control\HTTPResponse
     */
    public function index(HTTPRequest $request)
    {
        // Already signed in — nothing to create; go to the account.
        if (Security::getCurrentUser()) {
            return $this->redirect($this->accountLink());
        }

        // Registration turned off — behave like the page does not exist.
        if (!Checkout::member_creation_enabled()) {
            return $this->httpError(404);
        }

        return $this->renderRegister();
    }

    public function RegisterForm(): RegisterForm
    {
        return RegisterForm::create($this, 'RegisterForm');
    }

    /**
     * Render the form inside a holder Page → PageController (so the theme shell + storefront
     * controller extensions apply), falling back to this controller's own scope if no page_class.
     *
     * @return DBHTMLText|\SilverStripe\Control\HTTPResponse
     */
    protected function renderRegister()
    {
        $title = _t(self::class . '.Title', 'Create an account');

        $pageClass = Security::config()->get('page_class');
        if (!$pageClass || !class_exists((string) $pageClass)) {
            return $this->customise([
                'Title' => $title,
                'Form' => $this->RegisterForm(),
            ])->renderWith(['SilverShop\\Auth\\Register']);
        }

        $holderPage = Injector::inst()->create($pageClass);
        $holderPage->Title = $title;
        $holderPage->URLSegment = self::segment();
        // Random negative ID so the holder is never cached by ID.
        $holderPage->ID = -1 * random_int(1, 10000000);

        $controller = ModelAsController::controller_for($holderPage);
        $controller->setRequest($this->getRequest());
        $controller->doInit();

        return $controller->customise([
            'Title' => $title,
            'Form' => $this->RegisterForm(),
            'IsRegisterPage' => true,
        ])->renderWith(['SilverShop\\Auth\\Register', 'Page']);
    }

    protected function accountLink(): string
    {
        if (class_exists(AccountPage::class) && AccountPage::get()->exists()) {
            return (string) AccountPage::find_link();
        }
        return '/';
    }
}
