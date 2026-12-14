Feature:
        Ability to list properties in web

        Scenario: As admin I can access a list of all properties
                Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
                Given property "Hotel" with id "1111" exists
                Given property "Rural" with id "2222" exists
                When I am logged as "admin@dediez.software"
                When I go to "/es/admin/properties"
                Then the response status should be 200
                Then I see a table with 4 rows

        Scenario: As normal user I can't access a list of all properties
                Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
                Given user "user1@dediez.software" with role "ROLE_USER" exists
                Given property "Hotel" with id "1111" exists
                Given property "Rural" with id "2222" exists
                When I am logged as "user1@dediez.software"
                When I go to "/es/admin/properties"
                Then the response status should be 403

        Scenario: As owner I can access a list of all properties of my account
                Given account "MyCompany" with id "666" exists
                Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
                Given property "Hotel" with id "1111" of account "666" exists
                Given property "Rural" with id "2222" of account "666" exists
                Given property "Playa" with id "3333" exists
                When I am logged as "owner@dediez.software"
                When I go to "/es/properties"
                Then the response status should be 200
                Then I see a table with 4 rows

      Scenario: As an authenticated owner, I can list my properties via API
                Given account "MyCompany" with id "mycompany" exists
                Given user "owner@dediez.software" with role "ROLE_OWNER" with id "owner" of account "mycompany" exists
                Given property "Hotel" with id "111" of account "mycompany" exists
                Given property "Rural" with id "222" of account "mycompany" exists
                When I am authenticated in API as "owner@dediez.software"
                And I send a GET request to "/api/es/properties"
                Then the status code should be 200
                And the response JSON should be equal to:
                """
                [
                    {"property_id": "111", "name": "Hotel", "account_id": "mycompany", "property_type": "Hotel", "address": null, "postal_code": null, "destination_id": null, "country_id": null, "operating_regime": "owned", "operator_email": null, "operator_name": null, "operator_locale": null},
                    {"property_id": "222", "name": "Rural", "account_id": "mycompany", "property_type": "Hotel", "address": null, "postal_code": null, "destination_id": null, "country_id": null, "operating_regime": "owned", "operator_email": null, "operator_name": null, "operator_locale": null}
                ]
                """

      Scenario: As an authenticated owner, I only see properties of my own account via API
            Given account "MyCompany" with id "mycompany" exists
            Given account "OtherCompany" with id "othercompany" exists
            Given user "owner@dediez.software" with role "ROLE_OWNER" with id "owner" of account "mycompany" exists
            Given property "Hotel" with id "111" of account "mycompany" exists
            Given property "Other" with id "222" of account "othercompany" exists
            When I am authenticated in API as "owner@dediez.software"
            And I send a GET request to "/api/es/properties"
            Then the status code should be 200
            And the response JSON should be equal to:
            """
            [
                {"property_id": "111", "name": "Hotel", "account_id": "mycompany", "property_type": "Hotel", "address": null, "postal_code": null, "destination_id": null, "country_id": null, "operating_regime": "owned", "operator_email": null, "operator_name": null, "operator_locale": null}
            ]
            """

      Scenario: As admin I can list properties of any account via API passing account_id
            Given account "MyCompany" with id "mycompany" exists
            Given account "OtherCompany" with id "othercompany" exists
            Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
            Given property "Hotel" with id "111" of account "mycompany" exists
            Given property "Other" with id "222" of account "othercompany" exists
            When I am authenticated in API as "admin@dediez.software"
            And I send a GET request to "/api/es/properties?account_id=mycompany"
            Then the status code should be 200
            And the response JSON should be equal to:
            """
            [
                {"property_id": "111", "name": "Hotel", "account_id": "mycompany", "property_type": "Hotel", "address": null, "postal_code": null, "destination_id": null, "country_id": null, "operating_regime": "owned", "operator_email": null, "operator_name": null, "operator_locale": null}
            ]
            """

      Scenario: Not authenticated user cannot list properties via API
            When I send a GET request to "/api/es/properties"
            Then the status code should be 403

        Scenario: As owner I can see and filter properties by operating regime
                Given account "MyCompany" with id "666" exists
                Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
                Given property "Hotel Propio" with id "1111" of account "666" exists
                Given property "Hotel Franquiciado" with id "2222" of account "666" exists
                Given property "2222" has operating regime "franchised"
                When I am logged as "owner@dediez.software"
                When I go to "/es/properties"
                Then the response status should be 200
                Then I see a text "Régimen de explotación"
                Then I see a table with 4 rows
                When I filter by "operatingRegime" with "franchised"
                Then the response status should be 200
                Then I see a table with 3 rows
                Then I see a text "Hotel Franquiciado"
                Then I do not see a text "Hotel Propio"
                Then I see a text "<b>Franquiciada</b>"
                Then I do not see a text "<b>franchised</b>"

        Scenario: As admin I can filter properties by operating regime
                Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
                Given property "Hotel Propio" with id "1111" exists
                Given property "Hotel Arrendado" with id "2222" exists
                Given property "2222" has operating regime "leased_out"
                When I am logged as "admin@dediez.software"
                When I go to "/es/admin/properties"
                When I filter by "operatingRegime" with "leased_out"
                Then I see a table with 3 rows
                Then I see a text "Hotel Arrendado"
                Then I do not see a text "Hotel Propio"

        Scenario: As owner of an account without events, organizational carbon footprint nor property trip calculators I can't access the list of properties
                Given account "MyCompany" with id "666" exists
                Given account "666" has feature "events" disabled
                Given account "666" has feature "organizational_carbon_footprint" disabled
                Given account "666" has feature "property_trip_calculators" disabled
                Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
                When I am logged as "owner@dediez.software"
                When I go to "/es/properties"
                Then the response status should be 403

        Scenario: As owner of an account without property trip calculators I do not see the calculator actions of my properties
                Given account "MyCompany" with id "666" exists
                Given account "666" has feature "property_trip_calculators" disabled
                Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
                Given property "Hotel" with id "1111" of account "666" exists
                When I am logged as "owner@dediez.software"
                When I go to "/es/properties"
                Then the response status should be 200
                Then I do not see a link to "/es/carbon-footprint/property-trip-calculations/1111"
                Then I do not see a link to "/es/carbon-footprint/property-trip-calculations/1111/responses"
                Then I see a link to "/es/property-carbon-footprints/register?propertyId=1111"

        Scenario: As owner of an account without organizational carbon footprint I do not see the carbon footprint action of my properties
                Given account "MyCompany" with id "666" exists
                Given account "666" has feature "organizational_carbon_footprint" disabled
                Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
                Given property "Hotel" with id "1111" of account "666" exists
                When I am logged as "owner@dediez.software"
                When I go to "/es/properties"
                Then the response status should be 200
                Then I see a link to "/es/carbon-footprint/property-trip-calculations/1111"
                Then I do not see a link to "/es/property-carbon-footprints/register?propertyId=1111"

        Scenario: As manager I only see the properties I manage, without registering nor bulk actions
                Given account "MyCompany" with id "mycompany" exists
                Given user "ana@dediez.software" with role "ROLE_USER" with id "ana" of account "mycompany" exists
                Given property "Hotel" with id "111" of account "mycompany" exists
                Given property "Rural" with id "222" of account "mycompany" exists
                Given property "111" is managed by user "ana"
                When I am logged as "ana@dediez.software"
                When I go to "/es/properties"
                Then the response status should be 200
                Then I see a table with 2 rows
                Then I see a link to "/es/properties/edit/111"
                Then I do not see a link to "/es/properties/edit/222"
                Then I do not see a link to "/es/properties/register"
                Then I do not see a link to "/es/property-carbon-footprints/register?propertyId=111"
                Then I do not see a link with name "Exportar"
                When I go to "/es/properties/export"
                Then the response status should be 403
                When I go to "/es/properties"
                Then I do not see a text "Marcar / desmarcar todos"

        Scenario: As manager I see the properties in the menu
                Given account "MyCompany" with id "mycompany" exists
                Given user "ana@dediez.software" with role "ROLE_USER" with id "ana" of account "mycompany" exists
                Given property "Hotel" with id "111" of account "mycompany" exists
                Given property "Rural" with id "222" of account "mycompany" exists
                Given property "111" is managed by user "ana"
                When I am logged as "ana@dediez.software"
                When I go to "/es/profile"
                Then I see a link to "/es/properties"

        Scenario: As user without assignments I do not see the properties in the menu and my list is empty
                Given account "MyCompany" with id "mycompany" exists
                Given user "ana@dediez.software" with role "ROLE_USER" with id "ana" of account "mycompany" exists
                Given property "Hotel" with id "111" of account "mycompany" exists
                Given property "Rural" with id "222" of account "mycompany" exists
                When I am logged as "ana@dediez.software"
                When I go to "/es/profile"
                Then I do not see a link to "/es/properties"
                When I go to "/es/properties"
                Then the response status should be 200
                Then I see a table with 1 rows

        Scenario: As manager I only list the properties I manage via API
                Given account "MyCompany" with id "mycompany" exists
                Given user "ana@dediez.software" with role "ROLE_USER" with id "ana" of account "mycompany" exists
                Given property "Hotel" with id "111" of account "mycompany" exists
                Given property "Rural" with id "222" of account "mycompany" exists
                Given property "111" is managed by user "ana"
                When I am authenticated in API as "ana@dediez.software"
                And I send a GET request to "/api/es/properties"
                Then the status code should be 200
                And the response JSON should be equal to:
                """
                [
                    {"property_id": "111", "name": "Hotel", "account_id": "mycompany", "property_type": "Hotel", "address": null, "postal_code": null, "destination_id": null, "country_id": null, "operating_regime": "owned", "operator_email": null, "operator_name": null, "operator_locale": null}
                ]
                """

        Scenario: As user without assignments I receive an empty list via API
                Given account "MyCompany" with id "mycompany" exists
                Given user "ana@dediez.software" with role "ROLE_USER" with id "ana" of account "mycompany" exists
                Given property "Hotel" with id "111" of account "mycompany" exists
                Given property "Rural" with id "222" of account "mycompany" exists
                When I am authenticated in API as "ana@dediez.software"
                And I send a GET request to "/api/es/properties"
                Then the status code should be 200
                And the response JSON should be equal to:
                """
                []
                """
