Feature:
    I want to make sure that the system is allow to access the details of an user

    Scenario: As an admin, I can access to edit users
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users/edit/333"
        Then the response status should be 200
        Then I see a form

    Scenario: As normal user I can't edit users
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given user "user2@dediez.software" with id "333" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/admin/users/edit/333"
        Then the response status should be 403

    Scenario: As an admin, I can grant a new role to an user
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user2@dediez.software" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users/edit/333"
        When I submit a form with "roles:[1,2]" and button "Guardar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "Concedido acceso como"

    Scenario: As an admin, I can grant a new role to an user and exit
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user2@dediez.software" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users/edit/333"
        When I submit a form with "roles:[1,2]" and button "Guardar y salir"
        Then I am redirected to "/es/admin/users" 

    Scenario: As owner I can edit users of my account
            Given account "MyCompany" with id "666" exists
            Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists  
            Given user "user1@dediez.software" with id "333" of account "666" exists
            Given user "user2@dediez.software" with id "4444" exists
            When I am logged as "owner@dediez.software"
            When I go to "/es/users/edit/333"
            Then the response status should be 200

    Scenario: As owner I can't edit users of other accounts
            Given account "MyCompany" with id "666" exists
            Given account "OtherCompany" with id "44" exists
            Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists  
            Given user "user1@dediez.software" with id "333" of account "666" exists
            Given user "user2@dediez.software" with id "4444" of account "44" exists
            When I am logged as "owner@dediez.software"
            When I go to "/es/users/edit/4444"
            Then the response status should be 403

    Scenario: As an admin, I can't edit a super admin user
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users/edit/333"
        Then the response status should be 403

    Scenario: As an owner, I can't edit an admin of my account
        Given account "MyCompany" with id "666" exists
        Given user "owner@dediez.software" with role "ROLE_OWNER" of account "666" exists
        Given user "admin@dediez.software" with role "ROLE_ADMIN" with id "333" of account "666" exists
        When I am logged as "owner@dediez.software"
        When I go to "/es/users/edit/333"
        Then the response status should be 403

    Scenario: As an admin, unchecking the user role does not ungrant it
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user2@dediez.software" with role "ROLE_OWNER" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users/edit/333"
        When I submit a form with "roles:[1]" and button "Guardar"
        When I follow redirect
        Then the response status should be 200
        Then I do not see a text "Retirado acceso como"
