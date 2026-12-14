Feature:
    I want to choose which users of the account manage each property

    Background:
        Given account "MyCompany" with id "mycompany" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" with id "owner" of account "mycompany" exists
        Given user "ana@dediez.software" with role "ROLE_USER" with id "ana" of account "mycompany" exists
        Given user "luis@dediez.software" with role "ROLE_USER" with id "luis" of account "mycompany" exists
        Given property "Hotel" with id "111" of account "mycompany" exists

    Scenario: As an owner, I can assign several managers and see them in the list
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties/edit/111"
        Then the response status should be 200
        When I submit a form with "managerIds:[ana,luis]" and button "Guardar y salir"
        When I follow redirect
        Then I see a text "Propiedad actualizada con éxito"
        Then I see a text "ana@dediez.software, luis@dediez.software"
        Then user "ana@dediez.software" has 1 notifications with subject "Ahora gestionas la propiedad Hotel"
        Then user "luis@dediez.software" has 1 notifications with subject "Ahora gestionas la propiedad Hotel"

    Scenario: The selector shows the current managers
        Given property "111" is managed by user "ana"
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties/edit/111"
        Then I see an option "ana" in form field "managerIds" with attribute "selected" "selected"
        Then I see an option "luis" in form field "managerIds" without attribute "selected"

    Scenario: As an owner, I can leave a property without managers
        Given property "111" is managed by user "ana"
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties/edit/111"
        Then the response status should be 200
        When I submit a form with "managerIds:[]" and button "Guardar y salir"
        When I follow redirect
        Then I see a text "Propiedad actualizada con éxito"
        Then property "111" should be managed by users ""

    Scenario: A user loses the access when the assignment is removed
        Given property "111" is managed by user "ana"
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties/edit/111"
        Then the response status should be 200
        When I submit a form with "managerIds:[luis]" and button "Guardar y salir"
        When I follow redirect
        Then I see a text "Propiedad actualizada con éxito"
        When I am logged as "ana@dediez.software"
        When I go to "/es/properties/edit/111"
        Then the response status should be 403

    Scenario: The selector only offers users of the account without the owner role
        Given account "OtherCompany" with id "othercompany" exists
        Given user "eva@dediez.software" with role "ROLE_USER" with id "eva" of account "othercompany" exists
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties/edit/111"
        Then I see a text "ana@dediez.software"
        Then the form field "managerIds" does not offer "owner@dediez.software"
        Then the form field "managerIds" does not offer "eva@dediez.software"

    Scenario: As an owner, I am told when nobody can be a manager
        Given account "EmptyCompany" with id "emptycompany" exists
        Given user "alone@dediez.software" with role "ROLE_OWNER" with id "alone" of account "emptycompany" exists
        Given property "Rural" with id "222" of account "emptycompany" exists
        When I am logged as "alone@dediez.software"
        When I go to "/es/properties/edit/222"
        Then I see a text "No hay usuarios en la cuenta que puedan ser gestores"

    Scenario: As an admin impersonating the account, I can assign managers
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        When I am logged as "admin@dediez.software"
        When I impersonate account "MyCompany"
        When I go to "/es/properties/edit/111"
        Then the response status should be 200
        When I submit a form with "managerIds:[ana]" and button "Guardar y salir"
        When I follow redirect
        Then I see a text "Propiedad actualizada con éxito"
        Then property "111" should be managed by users "ana"

    Scenario: As a consultant impersonating an assigned account, I can assign managers
        Given account "Consultant" with id "consultant" is a consultant
        Given account "mycompany" has consultant "consultant"
        Given user "consultant@dediez.software" with role "ROLE_OWNER" of account "consultant" exists
        When I am logged as "consultant@dediez.software"
        When I impersonate account "MyCompany"
        When I go to "/es/properties/edit/111"
        Then the response status should be 200
        When I submit a form with "managerIds:[ana]" and button "Guardar y salir"
        When I follow redirect
        Then I see a text "Propiedad actualizada con éxito"
        Then property "111" should be managed by users "ana"

    Scenario: As an owner, I can edit the data and the managers at the same time
        Given property "111" is managed by user "ana"
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties/edit/111"
        When I submit a form with "name:OtherHotel|managerIds:[ana,luis]" and button "Guardar y salir"
        When I follow redirect
        Then I see a text "OtherHotel"
        Then property "111" should be managed by users "ana,luis"

    Scenario: The managers are kept when only the data is edited
        Given property "111" is managed by user "ana"
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties/edit/111"
        When I submit a form with "name:OtherHotel" and button "Guardar y salir"
        When I follow redirect
        Then I see a text "OtherHotel"
        Then property "111" should be managed by users "ana"
        Then user "ana@dediez.software" has 0 notifications with subject "Ahora gestionas la propiedad Hotel"

    Scenario: As an admin, I can't assign managers from the administration
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/properties/edit/111"
        Then the response status should be 200
        Then I do not see a form field "managerIds"

    Scenario: As a manager, I edit the property without changing its managers
        Given property "111" is managed by user "ana"
        When I am logged as "ana@dediez.software"
        When I go to "/es/properties/edit/111"
        Then the response status should be 200
        Then I do not see a form field "managerIds"
        When I submit a form with "name:OtherHotel" and button "Guardar y salir"
        When I follow redirect
        Then I see a text "OtherHotel"
        Then property "111" should be managed by users "ana"

    Scenario: As a manager, I can't force the managers in the request
        Given property "111" is managed by user "ana"
        When I am logged as "ana@dediez.software"
        When I go to "/es/properties/edit/111"
        When I submit a form with the forged field "managerIds" with values "ana,luis"
        Then I do not see a text "Propiedad actualizada con éxito"
        Then property "111" should be managed by users "ana"

    Scenario: The assignments are recorded with a readable text
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given property "111" is managed by user "ana"
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties/edit/111"
        Then the response status should be 200
        When I submit a form with "managerIds:[luis]" and button "Guardar y salir"
        When I follow redirect
        Then I see a text "Propiedad actualizada con éxito"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/events"
        Then I see a text "owner@dediez.software ha asignado a luis@dediez.software como gestor de la propiedad Hotel"
        Then I see a text "owner@dediez.software ha retirado a ana@dediez.software como gestor de la propiedad Hotel"
