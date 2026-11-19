<%-- silvershop-suite/auth — default (unstyled) register form template.
     Plain core field-holder markup so the form works on any theme; silvershop-suite/storefront overrides
     this with the token-based two-panel layout + strength meter + linked consent. --%>
<form $FormAttributes>
    <% if $Message %>
        <p id="{$FormName}_error" class="message $MessageType" role="alert">$Message</p>
    <% end_if %>

    <fieldset>
        <% loop $Fields %>
            $FieldHolder
        <% end_loop %>
    </fieldset>

    <% if $Actions %>
        <div class="Actions">
            <% loop $Actions %>$Field<% end_loop %>
        </div>
    <% end_if %>
</form>
