Feature:
    I want to make sure that the system is allow to remove an user

    Scenario: As an admin, I can access to remove users
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users/remove/333" with csrf token "remove"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Se ha eliminado al usuario"

    Scenario: As normal user I can't remove users
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given user "user2@dediez.software" with id "333" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/admin/users/remove/333" with csrf token "remove"
        Then the response status should be 403

    Scenario: As owner I can remove users of my account
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        Given user "user1@dediez.software" with id "333" of account "666" exists
        Given user "user2@dediez.software" with id "4444" exists
        When I am logged as "owner@dediez.software"
        When I go to "/es/users/remove/333" with csrf token "remove"
        When I follow redirect
        Then the response status should be 200

    Scenario: As owner I can't remove users of other accounts
        Given account "MyCompany" with id "666" exists
        Given account "OtherCompany" with id "44" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        Given user "user1@dediez.software" with id "333" of account "666" exists
        Given user "user2@dediez.software" with id "4444" of account "44" exists
        When I am logged as "owner@dediez.software"
        When I go to "/es/users/remove/4444" with csrf token "remove"
        Then the response status should be 403

    Scenario: An admin cannot remove a super admin
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users/remove/333" with csrf token "remove"
        Then the response status should be 403

    Scenario: An owner cannot remove an admin of the account
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        Given user "admin@dediez.software" with role "ROLE_ADMIN" with id "333" of account "666" exists
        When I am logged as "owner@dediez.software"
        When I go to "/es/users/remove/333" with csrf token "remove"
        Then the response status should be 403

    Scenario: Without a CSRF token the removal is refused
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users/remove/333"
        Then the response status should be 403

    Scenario: When a user is removed, their api tokens are revoked
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with id "333" exists
        Given user "user1@dediez.software" has an api token "hyd_removed_user_0000000000000000000000000000" named "Integration"
        Given user "admin@dediez.software" has an api token "hyd_admin_keeps_00000000000000000000000000000" named "Integration"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users/remove/333" with csrf token "remove"
        When I follow redirect
        Then the response status should be 200
        Then the api token "hyd_removed_user_0000000000000000000000000000" should be revoked
        Then user "admin@dediez.software" should have 1 active api tokens

    Scenario: A forged link does not remove a user
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I follow the forged link "/es/admin/users/remove/333?_token=csrf-token"
        Then the response status should be 403
        When I go to "/es/admin/users"
        Then I see a text "user1@dediez.software"
