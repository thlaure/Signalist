Feature: Digests and sources
  Background:
    Given I set the content type to JSON
    And there are default users
    And I am authenticated as "admin@signalist.app"

  Scenario: A first digest needs explicit consent
    When I send a "POST" request to "/api/v1/digests/first"
    Then the response status code should be 403
    And the JSON response should be a RFC 7807 problem

  Scenario: A first digest needs a source that has been read
    Given I send a "POST" request to "/api/v1/user/consent" with body:
      """
      {"purpose":"newsletter", "granted":true}
      """
    And I send a "POST" request to "/api/v1/user/consent" with body:
      """
      {"purpose":"external_ai", "granted":true}
      """
    When I send a "POST" request to "/api/v1/digests/first"
    Then the response status code should be 409
    And the JSON response "type" should equal "https://signalist.app/problems/no-active-source"
    When I send a "POST" request to "/api/v1/sources" with body:
      """
      {"url":"1.1.1.1/blog"}
      """
    Then the response status code should be 201
    And the JSON response "url" should equal "https://1.1.1.1/blog"
    And the JSON response "lastFetchedAt" should equal "null"
    When I send a "POST" request to "/api/v1/digests/first"
    Then the response status code should be 409
    And the JSON response "type" should equal "https://signalist.app/problems/source-not-read-yet"
    When I send a "GET" request to "/api/v1/digests"
    Then the response status code should be 200
    And the JSON response "canRequestFirst" should equal "false"

  Scenario: Request the first digest once
    Given I send a "POST" request to "/api/v1/user/consent" with body:
      """
      {"purpose":"newsletter", "granted":true}
      """
    And I send a "POST" request to "/api/v1/user/consent" with body:
      """
      {"purpose":"external_ai", "granted":true}
      """
    And I send a "POST" request to "/api/v1/sources" with body:
      """
      {"url":"https://1.1.1.1/rss"}
      """
    And every source has been read
    When I send a "GET" request to "/api/v1/digests"
    Then the JSON response "canRequestFirst" should equal "true"
    When I send a "POST" request to "/api/v1/digests/first"
    Then the response status code should be 202
    And the JSON response "kind" should equal "first"
    And the JSON response "status" should equal "queued"
    When I send a "GET" request to "/api/v1/digests"
    Then the JSON response "canRequestFirst" should equal "false"
    When I send a "POST" request to "/api/v1/digests/first"
    Then the response status code should be 409
    And the JSON response should be a RFC 7807 problem
