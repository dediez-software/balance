Feature:
    I want to make sure that the body of my notifications is shown without dangerous HTML

    Scenario: Dangerous HTML is removed from the body of a notification
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given notification with id "11111111-1111-1111-1111-111111111111" for user "user1@dediez.software" with body "<p>Hola</p><img src=x onerror=alert(1)><script>alert(2)</script>" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111"
        Then the response status should be 200
        Then I see a text "Hola"
        Then I do not see a text "onerror"
        Then I do not see a text "<script>alert(2)"

    Scenario: Links of the body of a notification are kept
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given notification with id "11111111-1111-1111-1111-111111111111" for user "user1@dediez.software" linking to "/health-check" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/notifications/11111111-1111-1111-1111-111111111111"
        Then the response status should be 200
        Then I see a text "/health-check"
