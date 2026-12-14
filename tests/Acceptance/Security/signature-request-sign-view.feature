Feature:
    Public signing page accessible via token link

    Scenario: A valid token shows the signing page
        Given account "MyCompany" with id "mycompany" exists
        Given signature request with id "fff-666" and account "mycompany" and token "valid-test-token-abc" exists
        When I go to "/es/sign/valid-test-token-abc"
        Then the response status should be 200
        Then I see a form

    Scenario: An invalid token returns 404
        When I go to "/es/sign/this-token-does-not-exist"
        Then the response status should be 404

    Scenario: A valid token for a signed request shows already-signed page
        Given account "MyCompany" with id "mycompany" exists
        Given signed signature request with id "ggg-777" and account "mycompany" and token "signed-token-xyz" exists
        When I go to "/es/sign/signed-token-xyz"
        Then the response status should be 200
        Then I see a text "ya ha sido firmado"

    Scenario: Submitting again the signature of a signed request does not rewrite the signed document
        Given account "MyCompany" with id "mycompany" exists
        Given signature request with id "hhh-888" and account "mycompany" and token "resign-token-hhh" exists
        When I go to "/es/sign/resign-token-hhh"
        Then I see a form
        Given signature request "hhh-888" is signed
        When I accept the document and sign it
        Then I am redirected to "/es/sign/resign-token-hhh"
        Then the signed document of signature request "hhh-888" is unchanged

    Scenario: The document cannot be signed without accepting it and the link is still valid
        Given account "MyCompany" with id "mycompany" exists
        Given signature request with id "iii-999" and account "mycompany" and token "not-accepted-token" exists
        When I go to "/es/sign/not-accepted-token"
        When I press "Firmar documento"
        Then the response status should be 422
        Then I see a text "Debes aceptar el contenido del documento"
        Then I see a link "Volver al documento" to "/es/sign/not-accepted-token"
        When I go to "/es/sign/not-accepted-token"
        Then the response status should be 200
        Then I see a form

    Scenario: The signer cannot change the accepted text
        Given account "MyCompany" with id "mycompany" exists
        Given signature request with id "jjj-000" and account "mycompany" and token "manipulated-token" and a readable document exists
        When I go to "/es/sign/manipulated-token"
        When I accept the document with the manipulated text "No acepto" and sign it
        Then the response status should be 200
        Then the signature request "jjj-000" has been signed accepting the text "He leído y acepto el contenido del documento."
