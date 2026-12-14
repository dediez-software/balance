Feature:
    Ability to list recorded events in web

    Scenario: As admin I can access a list of all recorded events
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given account "Minotour" with id "1111" exists
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/events"
        Then the response status should be 200
        Then I see a table with 1 rows

    Scenario: As normal user I can't access a list of all recorded events
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user1@dediez.software" with role "ROLE_USER" exists
        Given account "Minotour" with id "1111" exists
        Given account "Bioscore" with id "2222" exists
        When I am logged as "user1@dediez.software"
        When I go to "/es/admin/events"
        Then the response status should be 403

    Scenario: A legacy username with HTML is shown escaped in the events log
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "<b>legacy</b>" with id "aaaaaaaa-0000-0000-0000-000000000009" exists
        Given user with id "aaaaaaaa-0000-0000-0000-000000000009" has logged in
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/events"
        Then the response status should be 200
        Then I see a text "&lt;b&gt;legacy&lt;/b&gt;"
        Then I do not see a text "<b>legacy</b>"

    Scenario: An image in the name of a folder is not rendered in the events log
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user with id "aaaaaaaa-0000-0000-0000-000000000010" has registered folder "<img src='/injected-image'>Fotos"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/events"
        Then the response status should be 200
        Then I see a text "&lt;img src=&#039;/injected-image&#039;&gt;Fotos"
        Then I do not see a text "<img src='/injected-image'>"

    Scenario: Inline formatting in the name of a folder is shown as text in the events log
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user with id "aaaaaaaa-0000-0000-0000-000000000011" has registered folder "<b class='x'>Fotos</b>"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/events"
        Then the response status should be 200
        Then I see a text "&lt;b class=&#039;x&#039;&gt;Fotos&lt;/b&gt;"
        Then I do not see a text "<b>Fotos</b>"
        Then I do not see a text "<b class="

    Scenario: A removed user is shown struck through in the events log
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user with id "ffffffff-0000-0000-0000-000000000009" has logged in
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/events"
        Then the response status should be 200
        Then I see a text "<s>ffffffff-0000-0000-0000-000000000009</s>"

    Scenario: As admin I can filter the recorded events done by the AI assistant
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user with id "aaaaaaaa-0000-0000-0000-000000000001" has logged in
        Given user with id "aaaaaaaa-0000-0000-0000-000000000002" has been removed by the assistant execution "bbbbbbbb-0000-0000-0000-000000000001"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/events"
        Then I see a text "Hecho por el asistente"
        Then I see a text "Asistente IA</span>"
        When I filter by "byAssistant" with "1"
        Then the response status should be 200
        Then I see a text "Asistente IA</span>"
        Then I see a text "aaaaaaaa-0000-0000-0000-000000000002"
        Then I do not see a text "ha entrado en el sistema"
        When I filter by "byAssistant" with "0"
        Then the response status should be 200
        Then I see a text "ha entrado en el sistema"
        Then I do not see a text "Asistente IA</span>"
        Then I do not see a text "Eliminado el usuario"

    Scenario: A failed API login with HTML in the username is shown as text in the events log
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        When I send a POST request to "/api/login" with body:
        """
        {
            "username": "<script>alert(1)</script><img src=x onerror=alert(2)><b>xss</b>",
            "password": "x"
        }
        """
        Then the status code should be 401
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/events"
        Then the response status should be 200
        Then I do not see a text "<script>alert(1)"
        Then I do not see a text "<img src=x"
        Then I do not see a text "<b>xss</b>"
        Then I see a text "&lt;script&gt;alert(1)&lt;/script&gt;&lt;img src=x onerror=alert(2)&gt;&lt;b&gt;xss&lt;/b&gt;"

    Scenario: A folder name with HTML is shown as text in the events log
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user with id "aaaaaaaa-0000-0000-0000-000000000009" has registered folder "<script>alert(1)</script><b>carpeta</b>"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/events"
        Then the response status should be 200
        Then I do not see a text "<script>alert(1)"
        Then I do not see a text "<b>carpeta</b>"
        Then I see a text "&lt;script&gt;alert(1)&lt;/script&gt;&lt;b&gt;carpeta&lt;/b&gt;"

    Scenario: The name of an uploaded file with HTML is shown as text in the events log
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given user "user@dediez.software" with role "ROLE_USER" exists
        When I am logged as "user@dediez.software"
        When I go to "/es/library/media/upload"
        When I submit the upload form with file "picture.png" named "<img src=x onerror=alert(1)>"
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/events"
        Then the response status should be 200
        Then I see a text "Subido el archivo &lt;img src=x onerror=alert(1)&gt;"
        Then I do not see a text "<img src=x onerror=alert(1)>"

    Scenario: The identifier of a failed login with HTML is shown as text in the events log
        Given user "admin@dediez.software" with role "ROLE_ADMIN" exists
        Given my remember me cookie identifies "<img src=x onerror=alert(1)>"
        When I go to "/es/recover-password"
        Then the response status should be 200
        When I am logged as "admin@dediez.software"
        When I go to "/es/admin/events"
        Then the response status should be 200
        Then I see a text "Intento fallido de login con el usuario &lt;img src=x onerror=alert(1)&gt;"
        Then I do not see a text "<img src=x onerror=alert(1)>"
