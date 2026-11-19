<%-- silvershop-suite/auth — default (unstyled) create-account layout.
     Functional fallback so /register works on any theme (incl. the startup theme). The
     silvershop-suite/storefront theme overrides this file with the fully styled, token-based panel. --%>
<div class="silvershop-auth silvershop-auth--register typography">
    <h1><% if $Title %>$Title<% else %><%t SilverShop\Auth\Control\RegisterController.Title 'Create an account' %><% end_if %></h1>
    <p><%t SilverShop\Auth\Control\RegisterController.Lede 'Create an account to track orders and check out faster next time.' %></p>
    $Form
    <p><a href="{$BaseHref}Security/login"><%t SilverShop\Auth\Control\RegisterController.HaveAccount 'Already have an account? Sign in' %></a></p>
</div>
