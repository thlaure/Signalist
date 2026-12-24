Feature: Screens - change the reading screen
  As a reader
  I want to change my reading screen in my own words
  So that the app fits what I need

  Background:
    Given I set the content type to JSON
    And there are default users
    And I am authenticated as "admin@signalist.app"

  Scenario: The original screen by default
    When I send a "GET" request to "/api/v1/screen"
    Then the response status code should be 200
    And the JSON response should contain "available"
    And the JSON response should contain "trial"

  Scenario: Going back to the original screen always works
    When I send a "DELETE" request to "/api/v1/screen"
    Then the response status code should be 204
    When I send a "DELETE" request to "/api/v1/screen/trial"
    Then the response status code should be 204

  Scenario: A change needs words
    When I send a "PUT" request to "/api/v1/screen/trial" with body:
      """
      {"words": " "}
      """
    Then the response status code should be 422
    And the JSON response should be a RFC 7807 problem

  Scenario: There is nothing to keep without a trial
    When I send a "POST" request to "/api/v1/screen/trial/keep"
    Then the response status code should be 409

  Scenario: Nobody can see or change the screen of a team they are not in
    Given I send a "POST" request to "/api/v1/organizations" with body:
      """
      {"name": "Les Devs"}
      """
    And I store the response "id" as "teamId"
    And I am authenticated as "user@signalist.app"
    When I send a "GET" request to "/api/v1/organizations/stored:teamId/screen"
    Then the response status code should be 404
    When I send a "DELETE" request to "/api/v1/organizations/stored:teamId/screen"
    Then the response status code should be 404

  Scenario: The screen is not public
    Given I am not authenticated
    When I send a "GET" request to "/api/v1/screen"
    Then the response status code should be 401
