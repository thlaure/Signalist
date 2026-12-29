Feature: Support - tickets, votes and private messages
  As someone who uses the app
  I want to say what is wrong or missing
  So that the creator knows what to do first

  Background:
    Given I set the content type to JSON
    And there are default users
    And I am authenticated as "user@signalist.app"

  Scenario: The list says what is available
    When I send a "GET" request to "/api/v1/tickets"
    Then the response status code should be 200
    And the response should be JSON

  Scenario: Tickets that look like a title
    When I send a "GET" request to "/api/v1/tickets/similar?title=email"
    Then the response status code should be 200
    And the response should be JSON

  Scenario: An empty ticket is refused
    When I send a "POST" request to "/api/v1/tickets" with body:
      """
      {"kind": "bug", "title": " ", "body": ""}
      """
    Then the response status code should be 422

  Scenario: Nobody votes for a ticket that does not exist
    When I send a "PUT" request to "/api/v1/tickets/019b0000-0000-7000-8000-000000000000/vote"
    Then the response status code should be 404

  Scenario: Only the administrators of a team choose its look
    When I send a "POST" request to "/api/v1/organizations" with body:
      """
      {"name": "Editorial"}
      """
    Then the response status code should be 201
    And I store the response "id" as "teamId"
    When I send a "PUT" request to "/api/v1/organizations/stored:teamId/mail-theme" with body:
      """
      {"color": "#047857", "style": "band", "name": "Editorial"}
      """
    Then the response status code should be 204
    When I send a "GET" request to "/api/v1/organizations/stored:teamId/mail-theme"
    Then the JSON response "style" should equal "band"
    Given I am authenticated as "admin@signalist.app"
    When I send a "GET" request to "/api/v1/organizations/stored:teamId/mail-theme"
    Then the response status code should be 404
