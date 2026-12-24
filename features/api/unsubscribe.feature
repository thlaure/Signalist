Feature: One-click unsubscribe
  As a digest reader
  I want to unsubscribe from a link without logging in
  So that I stop receiving emails

  Scenario: An invalid signature is refused
    When I send a "POST" request to "/api/v1/unsubscribe?userId=550e8400-e29b-41d4-a716-446655440000&signature=invalid"
    Then the response status code should be 400
    And the JSON response should be a RFC 7807 problem

  Scenario: Opening the link with GET does nothing
    When I send a "GET" request to "/api/v1/unsubscribe?userId=550e8400-e29b-41d4-a716-446655440000&signature=invalid"
    Then the response status code should be 405
    And the JSON response should be a RFC 7807 problem
