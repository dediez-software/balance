Feature:
    I want to make sure that a visitor can calculate the footprint of their trip to a property without logging in

    Scenario: A visitor submits the form and sees the emissions of their trip
        Given account "MyCompany" with id "666" exists
        Given property "Hotel A" with id "777" of account "666" exists
        Given property "777" is located at "40.4680", "-3.6160"
        Given mobility "Coche" with id "M1" and emission factor for the current year exists
        Given overnight stay "Hotel" with id "O1" and emission factor for the current year exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given place "sevilla" named "Sevilla, España" at "37.3891", "-5.9845" exists
        When I go to "/es/carbon-footprint/property-trip/token-abc"
        Then I am redirected to route "public_carbon_footprint_property_trip_trip"
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        Then the response status should be 200
        Then I see a text "Calculadora de huella de tu viaje"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "cameFromAnotherCity:yes|originPlaceReference:sevilla|[legs][0][mobilityId]:M1|[legs][0][vehicleOccupants]:1|[legs][0][manualDistanceKm]:400|roundTrip:yes|trips:1|nights:2" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        Then the response status should be 200
        Then I see a text "Tu huella de carbono"
        Then I see a text "kg CO₂eq"
        Then trip calculation link "TL1" should have 1 trip calculations
        Then trip calculation of link "TL1" should have destination "Hotel A"

    Scenario: A local visitor does not answer the trip questions
        Given account "MyCompany" with id "666" exists
        Given property "Museo A" with id "777" of account "666" exists
        Given property "777" is located at "40.4680", "-3.6160"
        Given property "777" has type "Other"
        Given mobility "Coche" with id "M1" and emission factor for the current year exists
        Given overnight stay "Hotel" with id "O1" and emission factor for the current year exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        Then the response status should be 200
        Then I see a text "¿Te has desplazado desde otra ciudad?"
        Then I see a text "¿Dormiste alguna noche fuera de tu casa?"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "cameFromAnotherCity:no|overnight:yes|nights:2|people:3" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        Then the response status should be 200
        Then I see a text "No te has desplazado desde otra ciudad"
        Then I see a text "Noches declaradas: 2 · Personas alojadas: 3"
        Then trip calculation link "TL1" should have 1 trip calculations

    Scenario: An accommodation property does not ask about the overnight stay
        Given account "MyCompany" with id "666" exists
        Given property "Hotel A" with id "777" of account "666" exists
        Given property "777" is located at "40.4680", "-3.6160"
        Given overnight stay "Hotel" with id "O1" and emission factor for the current year exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        Then the response status should be 200
        Then I do not see a text "¿Dormiste alguna noche fuera de tu casa?"
        Then I see a text "¿Te has desplazado desde otra ciudad?"
        Then I see a text "Nº de noches"
        Then I see a text "Nº de personas alojadas"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "cameFromAnotherCity:no|nights:2|people:3" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        Then the response status should be 200
        Then I see a text "Noches declaradas: 2 · Personas alojadas: 3"
        Then trip calculation link "TL1" should have 1 trip calculations

    Scenario: An accommodation property requires the nights
        Given account "MyCompany" with id "666" exists
        Given property "Hotel A" with id "777" of account "666" exists
        Given property "777" is located at "40.4680", "-3.6160"
        Given overnight stay "Hotel" with id "O1" and emission factor for the current year exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "cameFromAnotherCity:no|nights:0|people:1" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_trip"
        Then I see a text "Debes indicar cuántas noches."
        Then trip calculation link "TL1" should have 0 trip calculations

    Scenario: Without a places provider the guest has to type the kilometres of every leg
        Given account "MyCompany" with id "666" exists
        Given property "Hotel A" with id "777" of account "666" exists
        Given property "777" has type "Other"
        Given mobility "Coche" with id "M1" and emission factor for the current year exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given the places provider is disabled
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        Then the response status should be 200
        When I tick the checkbox "consent_accepted"
        When I submit a form with "cameFromAnotherCity:yes|[legs][0][mobilityId]:M1|[legs][0][vehicleOccupants]:1|[legs][0][manualDistanceKm]:120|roundTrip:no|trips:1|overnight:no" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        Then trip calculation link "TL1" should have 1 trip calculations

    Scenario: A guest gets the places matching the query with a valid token
        Given account "MyCompany" with id "666" exists
        Given property "Hotel A" with id "777" of account "666" exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given place "sevilla" named "Sevilla, España" at "37.3891", "-5.9845" exists
        Given place "madrid" named "Madrid, España" at "40.4168", "-3.7038" exists
        When I go to "/es/carbon-footprint/property-trip/token-abc/places?query=sev&kind=city"
        Then the response status should be 200
        Then I see a JSON that should be equal to:
        """
        [{"value": "sevilla", "label": "Sevilla, España"}]
        """

    Scenario: Place suggestions are rejected with an invalid token
        When I go to "/es/carbon-footprint/property-trip/this-token-does-not-exist/places?query=sev&kind=city"
        Then the response status should be 404

    Scenario: An invalid token shows the invalid page
        When I go to "/es/carbon-footprint/property-trip/this-token-does-not-exist"
        Then the response status should be 404
        Then I see a text "Este enlace no es válido"

    Scenario: A calculator limited to overnight stays does not ask about the trip
        Given account "MyCompany" with id "666" exists
        Given property "Hotel A" with id "777" of account "666" exists
        Given overnight stay "Hotel" with id "O1" and emission factor for the current year exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" with scope "overnight_stay" exists
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        Then the response status should be 200
        Then I do not see a text "¿Te has desplazado desde otra ciudad?"
        Then I do not see a text "¿Dormiste alguna noche fuera de tu casa?"
        Then I see a text "Nº de noches"
        Then I see a text "Nº de personas alojadas"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "nights:2|people:2" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        Then the response status should be 200
        Then I see a text "Noches declaradas: 2 · Personas alojadas: 2"
        Then I do not see a text "Desplazamientos"
        Then trip calculation link "TL1" should have 1 trip calculations

    Scenario: A calculator limited to transport does not ask about the overnight stays
        Given account "MyCompany" with id "666" exists
        Given property "Hotel A" with id "777" of account "666" exists
        Given mobility "Coche" with id "M1" and emission factor for the current year exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" with scope "transport" exists
        Given the places provider is disabled
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        Then the response status should be 200
        Then I do not see a text "¿Te has desplazado desde otra ciudad?"
        Then I do not see a text "¿Dormiste alguna noche fuera de tu casa?"
        Then I see a text "¿Desde dónde viajaste?"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "originPlaceReference:Sevilla|[legs][0][mobilityId]:M1|[legs][0][vehicleOccupants]:1|[legs][0][manualDistanceKm]:120|roundTrip:no|trips:1" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        Then the response status should be 200
        Then I see a text "Desplazamientos"
        Then I do not see a text "Pernoctaciones"
        Then trip calculation link "TL1" should have 1 trip calculations

    Scenario: The link of an account without property trip calculators shows the invalid page
        Given account "MyCompany" with id "666" exists
        Given account "666" has feature "property_trip_calculators" disabled
        Given property "Hotel A" with id "777" of account "666" exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        Then the response status should be 404
        Then I see a text "Este enlace no es válido"

    Scenario: A guest of an account without compensation does not see the compensation call to action
        Given user "payment" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "666" exists
        Given account "666" has feature "compensation" disabled
        Given property "Hotel A" with id "777" of account "666" exists
        Given property "777" has type "Other"
        Given mobility "Coche" with id "M1" and emission factor for the current year exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given project "Reforestación" with id "1111" and price per tonne "20" exists
        Given project "1111" is adhered to account "666"
        Given credit purchase "2222" for account "666" and project "1111" requesting "10" tonnes exists
        Given credit purchase "2222" is validated with "10" tonnes and reference "REF-1"
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "cameFromAnotherCity:yes|[legs][0][mobilityId]:M1|[legs][0][vehicleOccupants]:1|[legs][0][manualDistanceKm]:400|roundTrip:yes|trips:1|overnight:no" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        Then the response status should be 200
        Then I see a text "Tu huella de carbono"
        Then I do not see a text "Compensa tu huella"
        Then I do not see a link with name "Compensar mi huella"

    Scenario: The checkout of an account that loses compensation shows the invalid page
        Given user "payment" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "666" exists
        Given property "Hotel A" with id "777" of account "666" exists
        Given property "777" has type "Other"
        Given mobility "Coche" with id "M1" and emission factor for the current year exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given european union country "España" with iso "ESP" and vat "21" and id "C-ES" exists
        Given project "Reforestación" with id "1111" and price per tonne "20" exists
        Given project "1111" is adhered to account "666"
        Given credit purchase "2222" for account "666" and project "1111" requesting "10" tonnes exists
        Given credit purchase "2222" is validated with "10" tonnes and reference "REF-1"
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "cameFromAnotherCity:yes|[legs][0][mobilityId]:M1|[legs][0][vehicleOccupants]:1|[legs][0][manualDistanceKm]:400|roundTrip:yes|trips:1|overnight:no" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        When I click on link "Compensar mi huella"
        When I click on link "Aportar"
        Then I see a text "Elige tu país para ver el desglose"
        When I submit a form with "mode:emissions|name:Ana|email:ana@example.com|country:ESP" and button "Recalcular"
        Then I see a text "Desglose"
        Given account "666" has feature "compensation" disabled
        When I submit a form with "mode:emissions|name:Ana|email:ana@example.com|country:ESP" and button "Pagar"
        Then the response status should be 404
        Then I see a text "Este enlace no es válido"
        Then there should be 0 contributions

    Scenario: The first load of the checkout of an account without compensation shows the invalid page
        Given user "payment" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "666" exists
        Given property "Hotel A" with id "777" of account "666" exists
        Given property "777" has type "Other"
        Given mobility "Coche" with id "M1" and emission factor for the current year exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given european union country "España" with iso "ESP" and vat "21" and id "C-ES" exists
        Given project "Reforestación" with id "1111" and price per tonne "20" exists
        Given project "1111" is adhered to account "666"
        Given credit purchase "2222" for account "666" and project "1111" requesting "10" tonnes exists
        Given credit purchase "2222" is validated with "10" tonnes and reference "REF-1"
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "cameFromAnotherCity:yes|[legs][0][mobilityId]:M1|[legs][0][vehicleOccupants]:1|[legs][0][manualDistanceKm]:400|roundTrip:yes|trips:1|overnight:no" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        When I click on link "Compensar mi huella"
        Given account "666" has feature "compensation" disabled
        When I click on link "Aportar"
        Then the response status should be 404
        Then I see a text "Este enlace no es válido"
        Then I do not see a text "Elige tu país para ver el desglose"

    Scenario: The first load of the checkout of a project no longer adhered to the account shows the invalid page
        Given user "payment" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "666" exists
        Given property "Hotel A" with id "777" of account "666" exists
        Given property "777" has type "Other"
        Given mobility "Coche" with id "M1" and emission factor for the current year exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given european union country "España" with iso "ESP" and vat "21" and id "C-ES" exists
        Given project "Reforestación" with id "1111" and price per tonne "20" exists
        Given project "1111" is adhered to account "666"
        Given credit purchase "2222" for account "666" and project "1111" requesting "10" tonnes exists
        Given credit purchase "2222" is validated with "10" tonnes and reference "REF-1"
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "cameFromAnotherCity:yes|[legs][0][mobilityId]:M1|[legs][0][vehicleOccupants]:1|[legs][0][manualDistanceKm]:400|roundTrip:yes|trips:1|overnight:no" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        When I click on link "Compensar mi huella"
        Given project "1111" is no longer adhered to account "666"
        When I click on link "Aportar"
        Then the response status should be 404
        Then I see a text "Este enlace no es válido"
        Then I do not see a text "Elige tu país para ver el desglose"

    Scenario: A property that changed account offers the projects of its current account
        Given user "payment" with role "ROLE_ADMIN" exists
        Given account "Previous" with id "666" exists
        Given account "Current" with id "667" exists
        Given property "Hotel A" with id "777" of account "667" exists
        Given property "777" has type "Other"
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given mobility "Coche" with id "M1" and emission factor for the current year exists
        Given social project "Escuela rural" with id "3333" and price per tonne "20" exists
        Given project "3333" is adhered to account "666"
        Given social project "Huerto urbano" with id "4444" and price per tonne "20" exists
        Given project "4444" is adhered to account "667"
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "cameFromAnotherCity:yes|[legs][0][mobilityId]:M1|[legs][0][vehicleOccupants]:1|[legs][0][manualDistanceKm]:400|roundTrip:yes|trips:1|overnight:no" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        When I click on link "Compensar mi huella"
        Then the response status should be 200
        Then I see a text "Huerto urbano"
        Then I do not see a text "Escuela rural"

    Scenario: A contribution to a property that changed account belongs to its current account
        Given user "payment" with role "ROLE_ADMIN" exists
        Given account "Previous" with id "666" exists
        Given account "Current" with id "667" exists
        Given property "Hotel A" with id "777" of account "667" exists
        Given property "777" has type "Other"
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given mobility "Coche" with id "M1" and emission factor for the current year exists
        Given european union country "España" with iso "ESP" and vat "21" and id "C-ES" exists
        Given project "Reforestación" with id "1111" and price per tonne "20" exists
        Given project "1111" is adhered to account "666"
        Given project "1111" is adhered to account "667"
        Given credit purchase "2222" for account "666" and project "1111" requesting "10" tonnes exists
        Given credit purchase "2222" is validated with "10" tonnes and reference "REF-1"
        Given credit purchase "3333" for account "667" and project "1111" requesting "10" tonnes exists
        Given credit purchase "3333" is validated with "10" tonnes and reference "REF-2"
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "cameFromAnotherCity:yes|[legs][0][mobilityId]:M1|[legs][0][vehicleOccupants]:1|[legs][0][manualDistanceKm]:400|roundTrip:yes|trips:1|overnight:no" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        When I click on link "Compensar mi huella"
        When I click on link "Aportar"
        When I submit a form with "mode:free|amount:40|name:Ana|email:ana@example.com|country:ESP" and button "Recalcular"
        When I submit a form with "mode:free|amount:40|name:Ana|email:ana@example.com|country:ESP" and button "Pagar"
        Then I am redirected to the payment gateway
        Then the only contribution should belong to account "667" backed by the credit of account "667"

    Scenario: Cancelling the payment of a contribution of the previous account of the property goes back to the result
        Given user "payment" with role "ROLE_ADMIN" exists
        Given account "Previous" with id "666" exists
        Given account "Current" with id "667" exists
        Given property "Hotel A" with id "777" of account "667" exists
        Given property "777" has type "Other"
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given european union country "España" with iso "ESP" and vat "21" and id "C-ES" exists
        Given social project "Escuela rural" with id "3333" and price per tonne "20" exists
        Given project "3333" is adhered to account "666"
        Given trip calculation "T1" of link "TL1" exists
        Given contribution "C1" of account "666" for project "3333" with "2" tonnes from "property_trip_calculation" "T1" is pending until "+12 hours"
        When I go to "/es/carbon-footprint/property-trip/token-abc/contribution/C1/cancel"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        Then the response status should be 200
        Then I see a text "Has cancelado el pago"
        Then I see a text "Tu huella de carbono"

    Scenario: Cancelling the payment of a contribution of the current account of the property goes back to the checkout
        Given user "payment" with role "ROLE_ADMIN" exists
        Given account "Previous" with id "666" exists
        Given account "Current" with id "667" exists
        Given property "Hotel A" with id "777" of account "667" exists
        Given property "777" has type "Other"
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given european union country "España" with iso "ESP" and vat "21" and id "C-ES" exists
        Given social project "Escuela rural" with id "3333" and price per tonne "20" exists
        Given project "3333" is adhered to account "667"
        Given trip calculation "T1" of link "TL1" exists
        Given contribution "C1" of account "667" for project "3333" with "2" tonnes from "property_trip_calculation" "T1" is pending until "+12 hours"
        When I go to "/es/carbon-footprint/property-trip/token-abc/contribution/C1/cancel"
        Then I am redirected to route "public_carbon_footprint_property_trip_contribution_checkout"
        Then the response status should be 200

    Scenario: Cancelling the payment of a contribution of another link is not found
        Given user "payment" with role "ROLE_ADMIN" exists
        Given account "Previous" with id "666" exists
        Given account "Current" with id "667" exists
        Given property "Hotel A" with id "777" of account "667" exists
        Given property "777" has type "Other"
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given property "Hotel B" with id "778" of account "667" exists
        Given trip calculation link with id "TL2" and token "token-other" for property "778" of account "667" exists
        Given social project "Escuela rural" with id "3333" and price per tonne "20" exists
        Given project "3333" is adhered to account "667"
        Given trip calculation "T2" of link "TL2" exists
        Given contribution "C1" of account "667" for project "3333" with "2" tonnes from "property_trip_calculation" "T2" is pending until "+12 hours"
        When I go to "/es/carbon-footprint/property-trip/token-abc/contribution/C1/cancel"
        Then the response status should be 404

    Scenario: The public pages of a property that changed account carry the branding of its current account
        Given user "payment" with role "ROLE_ADMIN" exists
        Given account "Previous" with id "666" exists
        Given account "Current" with id "667" exists
        Given account "666" has branding with primary colour "#8A2432"
        Given account "667" has branding with primary colour "#1F6B3A"
        Given property "Hotel A" with id "777" of account "667" exists
        Given property "777" has type "Other"
        Given active public landing for "property" "777" of account "667" with title "Bienvenido al Hotel A" exists
        Given trip calculation link with id "TL1" and token "token-abc" for property "777" of account "666" exists
        Given mobility "Coche" with id "M1" and emission factor for the current year exists
        Given social project "Huerto urbano" with id "4444" and price per tonne "20" exists
        Given project "4444" is adhered to account "667"
        When I go to "/es/carbon-footprint/property-trip/token-abc"
        Then the response status should be 200
        Then I see a text "--brand-primary:#1F6B3A"
        Then I do not see a text "#8A2432"
        Then I see a text "Bienvenido al Hotel A"
        When I go to "/es/carbon-footprint/property-trip/token-abc/trip"
        Then the response status should be 200
        Then I see a text "--brand-primary:#1F6B3A"
        Then I do not see a text "#8A2432"
        When I tick the checkbox "consent_accepted"
        When I submit a form with "cameFromAnotherCity:yes|[legs][0][mobilityId]:M1|[legs][0][vehicleOccupants]:1|[legs][0][manualDistanceKm]:400|roundTrip:yes|trips:1|overnight:no" and button "Calcular mi huella"
        Then I am redirected to route "public_carbon_footprint_property_trip_result"
        Then the response status should be 200
        Then I see a text "--brand-primary:#1F6B3A"
        Then I do not see a text "#8A2432"
        When I click on link "Compensar mi huella"
        Then the response status should be 200
        Then I see a text "--brand-primary:#1F6B3A"
        Then I do not see a text "#8A2432"
        Then I see a text "Huerto urbano"
