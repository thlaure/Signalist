Feature: Teams - shared sources and one digest
  As someone who works with others
  I want to share sources with my team
  So that everybody reads the same digest

  Background:
    Given I set the content type to JSON
    And there are default users
    And I am authenticated as "admin@signalist.app"

  Scenario: Create a team and see who is in it
    When I send a "POST" request to "/api/v1/organizations" with body:
      """
      {"name": "Editorial"}
      """
    Then the response status code should be 201
    And the response should be JSON
    And I store the response "id" as "teamId"
    When I send a "GET" request to "/api/v1/organizations/stored:teamId"
    Then the response status code should be 200
    And the response should be JSON
    And the JSON response "role" should equal "admin"

  Scenario: The first digest waits for a source
    When I send a "POST" request to "/api/v1/organizations" with body:
      """
      {"name": "Editorial"}
      """
    Then the response status code should be 201
    And I store the response "id" as "teamId"
    When I send a "GET" request to "/api/v1/organizations/stored:teamId/digests/first"
    Then the response status code should be 200
    And the JSON response "reason" should equal "no-active-source"

  Scenario: Someone outside the team cannot see its sources
    When I send a "POST" request to "/api/v1/organizations" with body:
      """
      {"name": "Editorial"}
      """
    Then the response status code should be 201
    And I store the response "id" as "teamId"
    Given I am authenticated as "user@signalist.app"
    When I send a "GET" request to "/api/v1/organizations/stored:teamId/sources"
    Then the response status code should be 404
    And the JSON response should be a RFC 7807 problem

  Scenario Outline: A team name can hold a dot, not a link
    When I send a "POST" request to "/api/v1/organizations" with body:
      """
      {"name": "<name>"}
      """
    Then the response status code should be <code>

    Examples:
      | name                 | code |
      | Node.js Paris        | 201  |
      | Win www.evil.example | 422  |
      | https://evil.example | 422  |
