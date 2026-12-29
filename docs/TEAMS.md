# Teams

A team shares sites and gets one weekly email. In the code, a team is an `Organization`.

## Who can do what

| | Administrator | Member | Reader |
|---|---|---|---|
| Role in the code | `admin` | `curator` | `reader` |
| Read the emails of the team | yes | yes | yes |
| Add and remove sites | yes | yes | no |
| Try and keep a changed screen | yes | yes | no |
| Invite, remove, change roles | yes | no | no |
| Look, day and hour of the email | yes | no | no |
| See the addresses of the members | yes | no | no |

A team always keeps an administrator. Personal sites and emails are never visible to the team.

## Joining and leaving

```mermaid
sequenceDiagram
    participant A as Administrator
    participant S as Signalist
    participant P as Invited person
    A->>S: Invite an address, with a role
    S->>P: Email with a link, valid 7 days
    P->>S: Sign up or log in with that address
    P->>S: Verify the address
    P->>S: Accept
    S-->>P: Sites and emails of the team
```

- The invitation belongs to the address: a forwarded link does not work for someone else.
- Joining turns nothing on. Each member agrees to the AI summaries and to the email for themselves.
- A new member receives the emails that leave after they joined.
- Someone who leaves keeps the emails already received, until the team closes. Copies not sent yet are cancelled. The sites they added stay.
- When the last member leaves, the team closes: its sites and its emails are deleted.

## One email, several copies

```mermaid
flowchart LR
    D[The moment of the team] --> C1[Copy of Ana]
    D --> C2[Copy of Ben]
    D --> C3[Copy of Chloe]
    C1 -- written first --> AI[Choice and summaries<br/>by the AI]
    AI --> I[Articles of the edition]
    I --> C1
    I --> C2
    I --> C3
```

- Everybody reads the same text, for the cost of one email. The three tries are shared by all the copies.
- The summaries use the language of the team, set from the one of its creator. The rest of the email uses the language of the reader.
- What a member reads or rates stays on their own copy. The ratings of the members who agree to the AI add up to sort the next articles of the team, without showing who gave them.

## Limits

A free team has 10 sites and 5 places. A person can manage 3 teams and send 20 invitations a day. Paid team plans exist in the code but cannot be bought yet.
