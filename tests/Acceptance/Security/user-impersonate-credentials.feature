Feature:
    Impersonating a user does not allow changing its credentials

    Background:
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given account "MyCompany" with id "333" allows api tokens
        Given user "user@dediez.software" with role "ROLE_USER" of account "333" exists

    Scenario: Impersonating a user I cannot enrol the authenticator app
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user@dediez.software" with csrf token "switch_user"
        When I go to "/es/profile/two-factor/totp" with csrf token "two-factor-totp"
        Then the response status should be 403

    Scenario: Impersonating a user I cannot create api tokens
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user@dediez.software" with csrf token "switch_user"
        When I go to "/es/profile/api-tokens/register"
        Then the response status should be 200
        When I submit a form with "name:Integration" and button "Crear token"
        Then the response status should be 403

    Scenario: Impersonating a user I cannot change its password
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user@dediez.software" with csrf token "switch_user"
        When I go to "/es/profile/change-password"
        When I submit a form with "oldPassword:apassword|[password][first]:1234|[password][second]:1234" and button "Guardar"
        Then the response status should be 403

    Scenario: Impersonating a user I do not see the credential options in the profile menu
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user@dediez.software" with csrf token "switch_user"
        When I go to "/es/profile"
        Then I do not see a text "Cambiar contraseña"
        Then I do not see a text "Segundo factor"
        Then I do not see a text "Tokens de API"
        Then I see a text "Volver a mi usuario"
