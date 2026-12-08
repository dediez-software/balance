Feature:
    Impersonating a user or an account does not allow signing documents nor requesting signatures

    Background:
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given account "AcmeAccount" with id "acme-account-id" exists
        Given signature request with id "impersonation-signature-id" and account "acme-account-id" and token "impersonation-token" exists
        Given signature envelope with id "impersonation-envelope-id" and account "acme-account-id" and 1 signers and token "impersonation-envelope-token" exists

    Scenario: Impersonating a user I cannot view a document to sign
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        When I go to "/es/sign/impersonation-token"
        Then the response status should be 403
        Then I see a text "No puedes firmar mientras suplantas"
        Then 0 emails with subject "Código de verificación" were sent to "signer@example.com"

    Scenario: Impersonating a user I cannot request an OTP
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        When I go to "/es/sign/impersonation-token/otp"
        Then the response status should be 403

    Scenario: Impersonating a user I cannot verify an OTP
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        When I send a POST request to "/es/sign/impersonation-token/otp" with "otp_code:000000"
        Then the response status should be 403
        Then I see a text "No puedes firmar mientras suplantas"

    Scenario: Impersonating a user I cannot sign a document
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        When I send a POST request to "/es/sign/impersonation-token" with "acceptance_text:x"
        Then the response status should be 403
        When I go to "/es/?_switch_user=_exit"
        When I go to "/es/sign/impersonation-token"
        Then the response status should be 302

    Scenario: Impersonating a user I cannot view, request nor verify the OTP of a signature envelope
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        When I go to "/es/signing/impersonation-envelope-token"
        Then the response status should be 403
        Then I see a text "No puedes firmar mientras suplantas"
        When I go to "/es/signing/impersonation-envelope-token/otp"
        Then the response status should be 403
        Then I see a text "No puedes firmar mientras suplantas"
        When I send a POST request to "/es/signing/impersonation-envelope-token/otp" with "otp_code:000000"
        Then the response status should be 403

    Scenario: Impersonating an account I cannot view a signature envelope
        Given account "AdminAccount" with id "admin-account-id" exists
        Given user "admin@dediez.software" with role "ROLE_ADMIN" of account "admin-account-id" exists
        When I am logged as "admin@dediez.software"
        When I impersonate account "AcmeAccount"
        When I go to "/es/signing/impersonation-envelope-token"
        Then the response status should be 403
        Then I see a text "No puedes firmar mientras suplantas"

    Scenario: Impersonating a user I can verify a signature
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        When I go to "/es/sign/verify/impersonation-signature-id"
        Then the response status should be 200

    Scenario: After leaving the impersonation the signing flow works as usual
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        When I go to "/es/?_switch_user=_exit"
        When I go to "/es/sign/impersonation-token"
        Then the response status should be 302
        Then the response redirects to "/es/sign/impersonation-token/otp"

    Scenario: Impersonating an owner I cannot request a signature
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "acme-account-id" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=owner@dediez.software" with csrf token "switch_user"
        When I go to "/es/admin/signatures/register"
        Then the response status should be 403

    Scenario: Impersonating an admin I cannot request a signature
        Given user "admin@dediez.software" with role "ROLE_ADMIN" of account "acme-account-id" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=admin@dediez.software" with csrf token "switch_user"
        When I go to "/es/admin/signatures/register"
        Then the response status should be 403

    Scenario: A consultant impersonating an assigned account cannot sign
        Given account "ConsultantAccount" with id "consultant-account-id" is a consultant
        Given account "acme-account-id" has consultant "consultant-account-id"
        Given user "consultant@dediez.software" with role "ROLE_OWNER" of account "consultant-account-id" exists
        Given signature envelope with id "consultant-envelope-id" and account "acme-account-id" and 1 signers and token "consultant-envelope-token" exists
        When I am logged as "consultant@dediez.software"
        When I impersonate account "AcmeAccount"
        When I go to "/es/signing/consultant-envelope-token"
        Then the response status should be 403
        Then I see a text "No puedes firmar mientras suplantas"
