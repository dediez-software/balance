Feature:
    I want to make sure that the system allows marking an emission factor group as the default one

    Scenario: As an admin, I can mark an emission factor group as default
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given emission factor group "Group 1" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/emission-factor-groups/set-default/333" with csrf token "emission-factor-group-default"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Se ha marcado Group 1 como grupo de coeficientes por defecto"

    Scenario: Marking a group as default unmarks the previous default one
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given emission factor group "Group 1" with id "333" exists
        Given emission factor group "Group 2" with id "444" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/emission-factor-groups/set-default/333" with csrf token "emission-factor-group-default"
        When I go to "/es/admin/emission-factor-groups/set-default/444" with csrf token "emission-factor-group-default"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Se ha marcado Group 2 como grupo de coeficientes por defecto"

    Scenario: As normal user I can't mark an emission factor group as default
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given emission factor group "Group 1" with id "333" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/admin/emission-factor-groups/set-default/333" with csrf token "emission-factor-group-default"
        Then the response status should be 403

    Scenario: Marking a group as default without a CSRF token is forbidden
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given emission factor group "Group 1" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/emission-factor-groups/set-default/333"
        Then the response status should be 403

    Scenario: Marking a group as default with the public stateless token is forbidden
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given emission factor group "Group 1" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/emission-factor-groups/set-default/333?_token=csrf-token" from the same origin
        Then the response status should be 403
