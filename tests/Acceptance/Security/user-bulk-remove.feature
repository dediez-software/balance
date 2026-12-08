Feature:
    Bulk actions over users respect the hierarchy of roles and do not leak server details

    Scenario: An admin cannot bulk remove a super admin
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "superadmin@dediez.software" with role "ROLE_SUPER_ADMIN" with id "333" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/users"
        When I tick the checkbox "admin_bulk_user[elements][1]"
        When I submit a form with "action:remove" and button "Realizar"
        When I follow redirect
        Then the response status should be 200
        Then I see a text "No se ha podido eliminar el usuario 333"
        Then I do not see a text "#0 "
        When I go to "/es/admin/users/edit/333"
        Then the response status should be 403
        When I go to "/es/admin/users"
        Then I see a text "superadmin@dediez.software"
