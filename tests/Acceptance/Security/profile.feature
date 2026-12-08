Feature:
    Any user can access and update his profile

    Scenario: Profile is reacheable for logged user
        Given user "admin@dediez.software" with role "ROLE_USER" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/profile"
        Then the response status should be 200
        Then I see a form

    Scenario: As a logged user I can pick a profile picture from the library
        Given account "MyCompany" with id "666" exists
        Given user "user@dediez.software" with role "ROLE_USER" of account "666" exists
        Given media "avatar.png" with id "1111" of account "666" uploaded by "user@dediez.software" exists
        When I am logged as "user@dediez.software"
        When I go to "/es/profile"
        When I submit a form with "preferredLocale:es|picture:1111" and button "Guardar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Tu perfil se ha actualizado correctamente"
        Then I see a text "es/library/media/1111/show"

    Scenario: A picture picked for the profile becomes visible to the whole platform
        Given account "MyCompany" with id "666" exists
        Given user "user@dediez.software" with role "ROLE_USER" of account "666" exists
        Given media "avatar.png" with id "1111" of account "666" uploaded by "user@dediez.software" exists
        When I am logged as "user@dediez.software"
        When I go to "/es/profile"
        When I submit a form with "preferredLocale:es|picture:1111" and button "Guardar"
        When I follow redirect
        Then the response status should be 200
        Then the file "avatar.png" has the visibility "System"
        Then the file "avatar.png" is not shared in the library

    Scenario: As a logged user I can remove my profile picture
        Given account "MyCompany" with id "666" exists
        Given user "user@dediez.software" with role "ROLE_USER" of account "666" exists
        Given media "avatar.png" with id "1111" of account "666" uploaded by "user@dediez.software" exists
        When I am logged as "user@dediez.software"
        When I go to "/es/profile"
        When I submit a form with "preferredLocale:es|picture:1111" and button "Guardar"
        When I follow redirect
        When I go to "/es/profile"
        Then I see a text "es/library/media/1111/show"
        When I submit a form with "preferredLocale:es|picture:" and button "Guardar"
        When I follow redirect
        Then the response status should be 200
        Then I do not see a text "es/library/media/1111/show"

    Scenario: A user cannot share a media of a teammate through the profile picture
        Given account "MyCompany" with id "666" exists
        Given user "user@dediez.software" with role "ROLE_USER" of account "666" exists
        Given user "teammate@dediez.software" with role "ROLE_USER" of account "666" exists
        Given media "avatar.png" with id "1111" of account "666" uploaded by "teammate@dediez.software" exists
        When I am logged as "user@dediez.software"
        When I go to "/es/profile"
        When I submit a form with "preferredLocale:es|picture:1111" and button "Guardar"
        Then I see a text "No puedes usar ese archivo en este campo"
        Then the file "avatar.png" has the visibility "Account"

    Scenario: As a logged user I can update my preferred locale
        Given user "user@dediez.software" with role "ROLE_USER" exists
        When I am logged as "user@dediez.software"
        When I go to "/es/profile"
        When I submit a form with "preferredLocale:en" and button "Guardar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Tu perfil se ha actualizado correctamente"

    Scenario: A picture of another account is not revealed
        Given user "user@dediez.software" with role "ROLE_USER" exists
        Given media "secreto.png" with id "2222" of account "0190f3a4-1b2c-7d3e-8f40-0000000000a1" exists
        When I am logged as "user@dediez.software"
        When I go to "/es/profile"
        When I submit a form with "preferredLocale:es|picture:2222" and button "Guardar"
        Then I see a text "No puedes usar ese archivo"
        Then I do not see a text "secreto.png"
