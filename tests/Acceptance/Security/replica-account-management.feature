Feature:
    In a replica platform the accounts and the users of the accounts are managed in the source platform

    Scenario: In replica mode the account list has no register button nor bulk actions
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "Minotour" with id "1111" exists
        Given this platform is a synchronization replica
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts"
        Then the response status should be 200
        Then I do not see a link to "/es/admin/accounts/register"
        Then I do not see a text "Marcar / desmarcar todos"

    Scenario: In replica mode an account cannot be registered
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given this platform is a synchronization replica
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/register"
        Then the response status should be 403

    Scenario: In replica mode the synchronized fields of an account are disabled
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "Minotour" with id "1111" exists
        Given this platform is a synchronization replica
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/edit/1111"
        Then the response status should be 200
        Then I see a text "Esta plataforma recibe las cuentas del ERP"
        Then the form field "name" is disabled
        Then the form field "active" is disabled
        Then the form field "type" is disabled
        Then the form field "consultantAccountId" is disabled

    Scenario: In replica mode the api tokens permission of an account can be changed
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "Minotour" with id "1111" exists
        Given this platform is a synchronization replica
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts/edit/1111"
        When I submit a form with "apiTokensEnabled:1" and button "Guardar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Cuenta actualizada"

    Scenario: In replica mode the admin registers users without account
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "Minotour" with id "1111" exists
        Given this platform is a synchronization replica
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users/register"
        Then the response status should be 200
        Then I see a text "aquí solo se pueden dar de alta usuarios sin cuenta"
        Then I do not see a text "admin_register_user[account]"
        When I submit a form with "username:other-admin@dediez.software|password:333" and button "Registrar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Usuario creado correctamente"

    Scenario: In replica mode the owner does not see the register button of users
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        Given this platform is a synchronization replica
        When I am logged as "owner@dediez.software"
        When I go to "/es/users"
        Then the response status should be 200
        Then I do not see a link to "/es/users/register"

    Scenario: In replica mode the catalog roles of a user with account are not editable
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" with id "333" of account "666" exists
        Given this platform is a synchronization replica
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users/edit/333"
        Then the response status should be 200
        Then I see a text "de este usuario se gestionan en el ERP"
        Then I see a text "Roles del ERP"
        Then the form field "roles" does not offer "Propietario"
        Then the form field "roles" does not offer "Administrador"

    Scenario: Outside replica mode the account list shows the register button
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts"
        Then the response status should be 200
        Then I see a link to "/es/admin/accounts/register"
        Then I see a text "Marcar / desmarcar todos"
