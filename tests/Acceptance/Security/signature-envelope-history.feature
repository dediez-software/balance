Feature:
    Ability to view the history of a signature envelope in web

    Scenario: As admin I can see the history of a signature request
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-history-1" and account "mycompany" and 2 signers and token "env-history-token-1" exists
        When I go to "/es/signing/env-history-token-1"
        When I accept the document and sign it
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/signatures/env-history-1/history"
        Then the response status should be 200
        Then I see a text "Enlace de firma enviado"

    Scenario: As normal user I can't see the history
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given account "MyCompany" with id "mycompany" exists
        Given signature envelope with id "env-history-2" and account "mycompany" and 2 signers and token "env-history-token-2" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/admin/signatures/env-history-2/history"
        Then the response status should be 403
