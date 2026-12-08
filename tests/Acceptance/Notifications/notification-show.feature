Feature:
    I want to make sure that the body of my notifications is shown safely

    Scenario: The body of a broadcast is rendered as Markdown without scripts
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given notification with id "11111111-1111-1111-1111-111111111111" for user "user1@dediez.software" sent by "admin@dediez.software" with body "**hola** <script>alert(1)</script>" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111"
        Then the response status should be 200
        Then I do not see a text "<script>alert(1)"
        Then I see a text "<strong>hola</strong>"

    Scenario: Dangerous HTML is removed from the body of a system notification
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given notification with id "11111111-1111-1111-1111-111111111111" for user "user1@dediez.software" with body "<p>Hola</p><img src=x onerror=alert(1)><script>alert(2)</script>" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111"
        Then the response status should be 200
        Then I see a text "Hola"
        Then I do not see a text "onerror"
        Then I do not see a text "<script>alert(2)"

    Scenario: The body of a system notification keeps its template HTML and links
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given notification with id "11111111-1111-1111-1111-111111111111" for user "user1@dediez.software" linking to "/health-check" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111"
        Then the response status should be 200
        Then I see a text "<p>Cuerpo <a href"
        Then I see a text "/health-check"

    Scenario: The email of a broadcast renders its body as Markdown without scripts
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/notifications/send"
        When I submit a form with "audienceType:AllPlatform|[channels][1]:Email|subject:Aviso del broadcast|body:**hola** <script>alert(1)</script>" and button "Enviar"
        When the queued notification deliveries are processed
        When I follow redirect
        Then I see a text "Notificación encolada para envío"
        Then I received an email with subject "Aviso del broadcast" to "user1@dediez.software"
        Then the email with subject "Aviso del broadcast" to "user1@dediez.software" contains "<strong>hola</strong>"
        Then the email with subject "Aviso del broadcast" to "user1@dediez.software" does not contain "<script>alert(1)"
