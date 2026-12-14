Feature:
    I want to make sure that the software allow to register a property

    Scenario: As an admin, I can access to register new properties
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/properties/register"
        Then the response status should be 200
        Then I see a form

    Scenario: As normal user I can't register new properties
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/admin/properties/register"
        Then the response status should be 403

    Scenario: As an admin, I can register new properties
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/properties/register"
        When I submit a form with "name:Hotel" and button "Registrar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Propiedad creada correctamente"

    Scenario: As an owner, I can register new properties for my account
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties/register"
        When I submit a form with "name:Hotel" and button "Registrar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Propiedad creada correctamente"

    Scenario: As an owner, I can register a franchised property
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties/register"
        When I submit a form with "name:Hotel Franquiciado|[operatingRegime]:franchised" and button "Registrar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Propiedad creada correctamente"
        When I go to "/es/properties"
        When I filter by "operatingRegime" with "franchised"
        Then I see a text "Hotel Franquiciado"

    Scenario: As an owner, I can register a franchised property with the contact of the franchisee
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties/register"
        When I submit a form with "name:Hotel Franquiciado|[operatingRegime]:franchised|[operatorContact][email]:franquicia@hotel.es|[operatorContact][name]:Ana|[operatorContact][locale]:en" and button "Registrar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Propiedad creada correctamente"
        Then property named "Hotel Franquiciado" should have operator contact "franquicia@hotel.es"

    Scenario: As an owner, the exact location I pick sets the coordinates of the property
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        Given place "place-ref" named "Hotel Ritz, Madrid" at "40.4180", "-3.6940" exists
        When I am logged as "owner@dediez.software"
        When I go to "/es/properties/register"
        When I pick "place-ref" in the autocomplete "placeReference"
        When I submit a form with "name:Hotel Ritz|[info][placeReference]:place-ref" and button "Registrar"
        When I follow redirect
        Then the response status should be 200
        Then property named "Hotel Ritz" has place location "Hotel Ritz, Madrid" at "40.4180", "-3.6940"

    Scenario: As an owner, I can register a property for my account via API
        Given account "MyCompany" with id "mycompany" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" with id "owner" of account "mycompany" exists
        When I am authenticated in API as "owner@dediez.software"
        And I send a POST request to "/api/es/properties" with body:
        """
        {
            "name": "Hotel Test",
            "account_id": "mycompany"
        }
        """
        Then the status code should be 200
        And the response JSON should be similar to:
        """
        {
            "name": "Hotel Test",
            "account_id": "mycompany",
            "operating_regime": "owned"
        }
        """

    Scenario: As an owner, I can register a property leased out to third parties via API
        Given account "MyCompany" with id "mycompany" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" with id "owner" of account "mycompany" exists
        When I am authenticated in API as "owner@dediez.software"
        And I send a POST request to "/api/es/properties" with body:
        """
        {
            "name": "Hotel Arrendado",
            "account_id": "mycompany",
            "operating_regime": "leased_out"
        }
        """
        Then the status code should be 200
        And the response JSON should be similar to:
        """
        {
            "name": "Hotel Arrendado",
            "operating_regime": "leased_out"
        }
        """

    Scenario: As an owner, I can register a property with the contact of the franchisee via API
        Given account "MyCompany" with id "mycompany" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" with id "owner" of account "mycompany" exists
        When I am authenticated in API as "owner@dediez.software"
        And I send a POST request to "/api/es/properties" with body:
        """
        {
            "name": "Hotel Franquiciado",
            "account_id": "mycompany",
            "operating_regime": "franchised",
            "operator_email": "franquicia@hotel.es",
            "operator_name": "Ana",
            "operator_locale": "en"
        }
        """
        Then the status code should be 200
        And the response JSON should be similar to:
        """
        {
            "name": "Hotel Franquiciado",
            "operating_regime": "franchised",
            "operator_email": "franquicia@hotel.es",
            "operator_name": "Ana",
            "operator_locale": "en"
        }
        """

    Scenario: As an owner, I cannot register a property with an invalid contact email via API
        Given account "MyCompany" with id "mycompany" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" with id "owner" of account "mycompany" exists
        When I am authenticated in API as "owner@dediez.software"
        And I send a POST request to "/api/es/properties" with body:
        """
        {
            "name": "Hotel Test",
            "account_id": "mycompany",
            "operator_email": "not-an-email"
        }
        """
        Then the status code should be 422

    Scenario: As an owner, I cannot register a property with a contact email rejected by the domain via API
        Given account "MyCompany" with id "mycompany" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" with id "owner" of account "mycompany" exists
        When I am authenticated in API as "owner@dediez.software"
        And I send a POST request to "/api/es/properties" with body:
        """
        {
            "name": "Hotel Test",
            "account_id": "mycompany",
            "operator_email": ".ana@hotel.es"
        }
        """
        Then the status code should be 400

    Scenario: As an owner, I cannot register a property with an unknown operating regime via API
        Given account "MyCompany" with id "mycompany" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" with id "owner" of account "mycompany" exists
        When I am authenticated in API as "owner@dediez.software"
        And I send a POST request to "/api/es/properties" with body:
        """
        {
            "name": "Hotel Test",
            "account_id": "mycompany",
            "operating_regime": "rented"
        }
        """
        Then the status code should be 422

    Scenario: As an owner, I cannot register a property for another account via API
        Given account "MyCompany" with id "mycompany" exists
        Given account "OtherCompany" with id "othercompany" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" with id "owner" of account "mycompany" exists
        When I am authenticated in API as "owner@dediez.software"
        And I send a POST request to "/api/es/properties" with body:
        """
        {
            "name": "Hotel Test",
            "account_id": "othercompany"
        }
        """
        Then the status code should be 403

    Scenario: Not authenticated user cannot register a property via API
        When I send a POST request to "/api/es/properties" with body:
        """
        {
            "name": "Hotel Test",
            "account_id": "mycompany"
        }
        """
        Then the status code should be 403

    Scenario: As a manager, I can't register properties
        Given account "MyCompany" with id "mycompany" exists
        Given user "ana@dediez.software" with role "ROLE_USER" with id "ana" of account "mycompany" exists
        Given property "Hotel" with id "111" of account "mycompany" exists
        Given property "111" is managed by user "ana"
        When I am logged as "ana@dediez.software"
        When I go to "/es/properties/register"
        Then the response status should be 403
