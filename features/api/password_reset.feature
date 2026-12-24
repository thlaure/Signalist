Feature: Authentication - Password reset
  As a user who forgot their password
  I want to choose a new one from a link sent by email
  So that I can log in again

  Background:
    Given I set the content type to JSON
    And there are default users

  Scenario Outline: Asking for a link never reveals whether the account exists
    When I send a "POST" request to "/api/v1/auth/forgot-password" with body:
      """
      {"email": "<email>"}
      """
    Then the response status code should be 200
    And the response should be JSON
    And the JSON response "sent" should equal "true"

    Examples:
      | email                     |
      | admin@signalist.app       |
      | nonexistent@signalist.app |

  Scenario: Asking for a link with an invalid email
    When I send a "POST" request to "/api/v1/auth/forgot-password" with body:
      """
      {"email": "not-an-email"}
      """
    Then the response status code should be 422
    And the JSON response should be a RFC 7807 problem

  Scenario: Reset with an invalid signature
    When I send a "POST" request to "/api/v1/auth/reset-password" with body:
      """
      {
        "userId": "550e8400-e29b-41d4-a716-446655440000",
        "expiresAt": 9999999999,
        "signature": "invalid-signature",
        "password": "new password"
      }
      """
    Then the response status code should be 400
    And the JSON response should be a RFC 7807 problem
    And the JSON response "type" should equal "https://signalist.app/problems/invalid-reset-link"

  Scenario: Reset with a password too short
    When I send a "POST" request to "/api/v1/auth/reset-password" with body:
      """
      {
        "userId": "550e8400-e29b-41d4-a716-446655440000",
        "expiresAt": 9999999999,
        "signature": "invalid-signature",
        "password": "short"
      }
      """
    Then the response status code should be 422
    And the JSON response should be a RFC 7807 problem
