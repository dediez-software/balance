Feature:
    I want to assign a manager to several properties at once from the properties list

    Background:
        Given account "MyCompany" with id "mycompany" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" with id "owner" of account "mycompany" exists
        Given user "ana@dediez.software" with role "ROLE_USER" with id "ana" of account "mycompany" exists
        Given user "luis@dediez.software" with role "ROLE_USER" with id "luis" of account "mycompany" exists
        Given property "Hotel" with id "111" of account "mycompany" exists
        Given property "Rural" with id "222" of account "mycompany" exists
        Given property "222" is managed by user "luis"

    Scenario: As an owner, I can add a manager to the selected properties keeping the current ones
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties"
        When I submit a form with "elements:[111,222]|action:assign-manager|managerId:ana" and button "Realizar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Se ha asignado el gestor a la propiedad 111"
        Then I see a text "Se ha asignado el gestor a la propiedad 222"
        Then I see a text "luis@dediez.software, ana@dediez.software"
        Then property "111" should be managed by users "ana"
        Then property "222" should be managed by users "luis,ana"
        Then user "ana@dediez.software" has 1 notifications with subject "Ahora gestionas la propiedad Hotel"
        Then user "ana@dediez.software" has 1 notifications with subject "Ahora gestionas la propiedad Rural"

    Scenario: As an owner, I must choose a manager
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties"
        When I submit a form with "elements:[111,222]|action:assign-manager" and button "Realizar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "No se ha podido realizar la acción; revisa el formulario y vuelve a intentarlo"
        Then property "111" should be managed by users ""
        Then property "222" should be managed by users "luis"
        Then user "ana@dediez.software" has 0 notifications with subject "Ahora gestionas la propiedad Hotel"

    Scenario: As an owner, I can still remove properties in bulk
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties"
        When I submit a form with "elements:[111]|action:remove" and button "Realizar"
        When I follow redirect
        Then I see a text "Se ha eliminado la propiedad 111"
