Feature:
    Ability for owners to deselect a project from their account

    Scenario: As an owner I can deselect a project
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        Given project "Item 1" with id "1111" exists
        Given project "1111" is adhered to account "666"
        When I am logged as "owner@dediez.software"
        When I go to "/es/projects/1111/deselect" with csrf token "project-deselect"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Se ha retirado el proyecto Item 1 de su cuenta"

    Scenario: As an owner belonging to another account I can't deselect a project not adhered to my account
        Given account "MyCompany" with id "666" exists
        Given account "OtherCompany" with id "777" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "777" exists
        Given project "Item 1" with id "1111" exists
        Given project "1111" is adhered to account "666"
        When I am logged as "owner@dediez.software"
        When I go to "/es/projects/1111/deselect" with csrf token "project-deselect"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "No se ha podido retirar el proyecto Item 1"

    Scenario: As an owner I can't deselect a project with available credits
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        Given project "Item 1" with id "1111" exists
        Given project "1111" is adhered to account "666"
        Given credit purchase "2222" for account "666" and project "1111" requesting "10" tonnes exists
        Given credit purchase "2222" is validated with "10" tonnes and reference "REF-1"
        When I am logged as "owner@dediez.software"
        When I go to "/es/projects/1111/deselect" with csrf token "project-deselect"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "No se puede retirar el proyecto Item 1: la cuenta tiene toneladas disponibles"

    Scenario: Deselecting a project without a CSRF token is forbidden
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        Given project "Item 1" with id "1111" exists
        Given project "1111" is adhered to account "666"
        When I am logged as "owner@dediez.software"
        When I go to "/es/projects/1111/deselect"
        Then the response status should be 403

    Scenario: Deselecting a project with the public stateless token is forbidden
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        Given project "Item 1" with id "1111" exists
        Given project "1111" is adhered to account "666"
        When I am logged as "owner@dediez.software"
        When I go to "/es/projects/1111/deselect?_token=csrf-token" from the same origin
        Then the response status should be 403
