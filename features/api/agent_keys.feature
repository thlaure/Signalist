Feature: AI agents - personal keys
  As a reader who uses an AI agent
  I want to give it a key I can take back
  So that it reads my digests and nothing else

  Background:
    Given I set the content type to JSON
    And there are default users
    And I am authenticated as "admin@signalist.app"

  Scenario: Create a key and take it back
    When I send a "POST" request to "/api/v1/user/agent-keys" with body:
      """
      {"name": "Claude"}
      """
    Then the response status code should be 201
    And the response should be JSON
    And the JSON response should contain "token"
    And I store the response "id" as "keyId"
    When I send a "DELETE" request to "/api/v1/user/agent-keys/stored:keyId"
    Then the response status code should be 204

  Scenario: A key needs a name
    When I send a "POST" request to "/api/v1/user/agent-keys" with body:
      """
      {"name": ""}
      """
    Then the response status code should be 422
    And the JSON response should be a RFC 7807 problem

  Scenario: Nobody can delete the key of someone else
    When I send a "POST" request to "/api/v1/user/agent-keys" with body:
      """
      {"name": "Claude"}
      """
    Then the response status code should be 201
    And I store the response "id" as "keyId"
    Given I am authenticated as "user@signalist.app"
    When I send a "DELETE" request to "/api/v1/user/agent-keys/stored:keyId"
    Then the response status code should be 404
