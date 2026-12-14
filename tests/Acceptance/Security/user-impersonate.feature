Feature:
    Ability to impersonate other users as super admin

    Scenario: As super admin I see the impersonate action in the users list
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/admin/users"
        Then the response status should be 200
        Then I see a text "_switch_user=user1@dediez.software"
        Then I see a text "_token="

    Scenario: As admin I do not see the impersonate action in the users list
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users"
        Then the response status should be 200
        Then I do not see a text "_switch_user"

    Scenario: As super admin I can impersonate another user and it is recorded
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        When I go to "/es/profile"
        When I submit a form with "preferredLocale:en" and button "Guardar"
        Then the recorded events of "user1@dediez.software" are impersonated by "superadmin@dediez.software"

    Scenario: While impersonating I see the link to go back to my user
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        When I go to "/es/profile"
        Then the response status should be 200
        Then I see a text "Volver a mi usuario"
        Then I see a text "Suplantando a"
        Then I see a text "_switch_user=_exit"

    Scenario: Without impersonating I do not see the link to go back to my user
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/profile"
        Then the response status should be 200
        Then I do not see a text "Volver a mi usuario"

    Scenario: I can go back to my user after impersonating
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        When I go to "/es/?_switch_user=_exit"
        When I go to "/es/profile"
        Then the response status should be 200
        Then I do not see a text "Volver a mi usuario"

    Scenario: As admin I cannot impersonate another user
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        Then the response status should be 403

    Scenario: Events performed without impersonation are not marked as impersonated
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/profile"
        When I submit a form with "preferredLocale:en" and button "Guardar"
        Then no recorded event is impersonated

    Scenario: As super admin I cannot impersonate a user of an inactive account
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given inactive account "InactiveAccount" with id "inactive-account-id" exists
        Given user "inactive@dediez.software" with role "ROLE_USER" of account "inactive-account-id" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=inactive@dediez.software" with csrf token "switch_user"
        Then the response status should be 403

    Scenario: Starting and ending an impersonation are recorded
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        Then an event "userImpersonationStarted" is recorded for user "user1@dediez.software"
        When I go to "/es/?_switch_user=_exit"
        Then an event "userImpersonationEnded" is recorded for user "user1@dediez.software"

    Scenario: Switching directly from one impersonated user to another records both events with the right author
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given user "user2@dediez.software" with role "ROLE_USER" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        When I go to "/es/?_switch_user=user2@dediez.software" with csrf token "switch_user"
        When I go to "/es/profile"
        Then the response status should be 200
        Then I see a text "Suplantando a user2@dediez.software"
        Then an event "userImpersonationEnded" is recorded for user "user1@dediez.software"
        Then the event "userImpersonationStarted" of user "user2@dediez.software" is recorded by "superadmin@dediez.software" without impersonation

    Scenario: Logging out while impersonating records the end of the impersonation
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        When I go to "/es/logout" with csrf token "logout" as "_csrf_token"
        Then an event "userImpersonationEnded" is recorded for user "user1@dediez.software"

    Scenario: Switching user without csrf token is forbidden
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software"
        Then the response status should be 403
        When I go to "/es/profile"
        Then I do not see a text "Suplantando a"

    Scenario: Impersonating from an image request is denied even with the token
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user" as "_token" and header "Sec-Fetch-Dest" "image"
        Then the response status should be 403
        When I go to "/es/profile"
        Then I do not see a text "Suplantando a"

    Scenario: After switching user the token is not left in the URL
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "superadmin@dediez.software"
        When I go to "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        Then the response redirects to "/es/"
        Then the redirection does not contain "_token"

    Scenario: A forged link does not switch the user
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "superadmin@dediez.software"
        When I follow the forged link "/es/?_switch_user=user1@dediez.software&_token=csrf-token"
        Then the response status should be 403
        When I go to "/es/profile"
        Then I do not see a text "Suplantando a"

    Scenario: An image does not switch the user even with a valid token
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        When I am logged as "superadmin@dediez.software"
        When my browser loads the image "/es/?_switch_user=user1@dediez.software" with csrf token "switch_user"
        Then the response status should be 403
        When I go to "/es/profile"
        Then I do not see a text "Suplantando a"
