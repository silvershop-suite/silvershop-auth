<%-- Sent when someone tries to create an account with an address that already has one. Rides core's shared shop-email shell
     (SilverShop\Includes\OrderEmailHeader / OrderEmailFooter), so it looks like the other shop emails. --%>
<% include SilverShop\Includes\OrderEmailHeader Modifier="existing-account" %>
                        <tr>
                            <th class="silvershop-email__title-cell" scope="col" colspan="2">
                                <% if $SiteConfig.ShopEmailBrand %>$SiteConfig.ShopEmailBrand<% else %><span class="silvershop-email__brand">$SiteConfig.Title</span><% end_if %>
                                <h1 class="silvershop-email__title"><%t SilverShop\Auth\Service\ExistingAccountNotice.Title "You already have an account" %></h1>
                            </th>
                        </tr>
                        <tr>
                            <td class="silvershop-email__intro silvershop-typography" colspan="2">
                                <p><%t SilverShop\Auth\Service\ExistingAccountNotice.Intro "Someone, maybe you, tried to create an account with this email address. There already is one." %></p>
                                <p style="margin:22px 0;"><a class="silvershop-email__btn" href="$LoginLink"><%t SilverShop\Auth\Service\ExistingAccountNotice.SignIn "Sign in" %></a></p>
                                <p><%t SilverShop\Auth\Service\ExistingAccountNotice.Forgot "Forgot your password? Choose a new one:" %> <a href="$LostPasswordLink">$LostPasswordLink</a></p>
                                <p class="silvershop-email__muted" style="font-size:12px;color:#888888;"><%t SilverShop\Auth\Service\ExistingAccountNotice.Ignore "If this wasn't you, you can ignore this email. Nothing has changed." %></p>
                            </td>
                        </tr>
<% include SilverShop\Includes\OrderEmailFooter %>
