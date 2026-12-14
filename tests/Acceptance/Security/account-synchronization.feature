Feature:
    As a replica platform I apply the accounts and users that the source platform synchronizes

    Scenario: In replica mode the synchronization creates and links the account
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given this platform is a synchronization replica
        When the source synchronizes account "Hoteles Ejemplo" with ref "8de87304-f72e-4a62-bca9-313b27d068f3" granted "true" and active "true"
        Then the account "Hoteles Ejemplo" is linked to ref "8de87304-f72e-4a62-bca9-313b27d068f3"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts"
        Then the response status should be 200
        Then I see a text "Hoteles Ejemplo"

    Scenario: In replica mode the synchronization deactivates the linked account
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given this platform is a synchronization replica
        When the source synchronizes account "Hoteles Ejemplo" with ref "8de87304-f72e-4a62-bca9-313b27d068f3" granted "true" and active "true"
        When the source synchronizes account "Hoteles Ejemplo" with ref "8de87304-f72e-4a62-bca9-313b27d068f3" granted "false" and active "true"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/accounts"
        When I click on the action "Editar"
        Then the response status should be 200
        Then I see a form field "active" with value "0"

    Scenario: In replica mode the synchronization creates the user with its roles
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given this platform is a synchronization replica
        When the source synchronizes account "Hoteles Ejemplo" with ref "8de87304-f72e-4a62-bca9-313b27d068f3" granted "true" and active "true"
        When the source synchronizes user "ana@hotelesejemplo.com" of account ref "8de87304-f72e-4a62-bca9-313b27d068f3" with ref "5b0f6a52-7f0e-4d8e-9a43-6c2a3d1f9e10" granted "true" and roles "ROLE_OWNER"
        Then the user "ana@hotelesejemplo.com" is linked to ref "5b0f6a52-7f0e-4d8e-9a43-6c2a3d1f9e10"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users"
        Then the response status should be 200
        Then I see a text "ana@hotelesejemplo.com"
        Then I see a text "Propietario"

    Scenario: In replica mode revoking the user removes it from the list
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given this platform is a synchronization replica
        When the source synchronizes account "Hoteles Ejemplo" with ref "8de87304-f72e-4a62-bca9-313b27d068f3" granted "true" and active "true"
        When the source synchronizes user "ana@hotelesejemplo.com" of account ref "8de87304-f72e-4a62-bca9-313b27d068f3" with ref "5b0f6a52-7f0e-4d8e-9a43-6c2a3d1f9e10" granted "true" and roles "ROLE_OWNER"
        When the source synchronizes user "ana@hotelesejemplo.com" of account ref "8de87304-f72e-4a62-bca9-313b27d068f3" with ref "5b0f6a52-7f0e-4d8e-9a43-6c2a3d1f9e10" granted "false" and roles ""
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users"
        Then the response status should be 200
        Then I do not see a text "ana@hotelesejemplo.com"
