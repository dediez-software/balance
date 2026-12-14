Feature:
    The daily cost limit of the AI assistant in Hydra

    Scenario: Once the limit is reached no message is accepted
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "admin@dediez.software" has spent "5.000000" USD on the assistant today
        When I am logged as "admin@dediez.software"
        When I go to "/es/assistant/panel"
        Then I see a text "Hoy: 5,00 / 5,00 USD"
        When I submit a form with "text:Hola" and button "Enviar"
        Then the response status should be 422
        Then I see a text "Has alcanzado el límite diario del asistente"

    Scenario: Once the limit is reached no plan is executed
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given the assistant will call the tool "propose_plan" with:
            """
            {"summary": "Crear la cuenta Acme Labs", "steps": [{"tool": "register_account", "arguments": [{"name": "name", "value": "Acme Labs", "fromStep": null}, {"name": "active", "value": "true", "fromStep": null}]}]}
            """
        When I am logged as "admin@dediez.software"
        When I go to "/es/assistant/panel"
        When I submit a form with "text:Crea la cuenta Acme Labs" and button "Enviar"
        When the assistant processes its pending work
        Given user "admin@dediez.software" has spent "5.000000" USD on the assistant today
        When I execute the last plan
        Then the response status should be 422
        Then I see a text "Has alcanzado el límite diario del asistente"
        Then the plan of the last conversation has status "proposed"
        When I go to "/es/admin/accounts"
        Then I do not see a text "Acme Labs"

    Scenario: Removing the conversation does not give the spent budget back
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "admin@dediez.software" has spent "5.000000" USD on the assistant today
        When I am logged as "admin@dediez.software"
        When I remove the assistant conversation
        Then user "admin@dediez.software" has 0 assistant conversations
        When I go to "/es/assistant/panel"
        Then I see a text "Hoy: 5,00 / 5,00 USD"
        When I submit a form with "text:Hola" and button "Enviar"
        Then the response status should be 422
        Then I see a text "Has alcanzado el límite diario del asistente"

    Scenario: A queued conversation does not call the model once another one reaches the limit
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given the assistant will call the tool "list_accounts" spending "5.000000" USD
        Given the assistant will answer with text "No debería verse"
        When I am logged as "admin@dediez.software"
        When I go to "/es/assistant/panel"
        When I submit a form with "text:Primera consulta" and button "Enviar"
        When I go to "/es/assistant/panel"
        When I submit a form with "text:Segunda consulta" and button "Enviar"
        Then user "admin@dediez.software" has 2 assistant conversations
        When the assistant processes its pending work
        Then the assistant has made 1 requests
        Then the last message of the last conversation is failed with "Has alcanzado el límite diario del asistente"
