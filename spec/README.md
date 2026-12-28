# Specification

What every implementation does, whatever the language.

## Phases

```mermaid
stateDiagram-v2
    [*] --> checking
    checking --> checking: step
    checking --> checked: last chunk, no errors
    checking --> failed: last chunk, errors
    checked --> saving: start
    saving --> saving: step
    saving --> saved: last chunk
    saving --> failed: rows cannot be saved
```

- `position` counts the rows done in the current phase, and starts again from 0 in `saving`.
- `checking` goes through every row even after an error, and collects all errors.
- In `saving`, a chunk with errors is rolled back as a whole and ends the import. `position` and the counts then tell what
  earlier chunks have saved.
- An import that is not running (`checked`, `saved`, `failed`) is not changed by a step.

## Saving a chunk

One transaction does the following, in this order:

1. Lock the state of the import. A second request for the same import waits here.
2. Read the state after the lock has been taken, never before.
3. Check or save the rows from `position`.
4. Write the new state.

So a step needs no arguments: the server knows where to go on, and sending a step again is safe. The lock belongs to the
transaction, so it does not outlive a process that is killed.

When the rows cannot be saved, the failure is written in a second transaction after the rollback, but only if the position is
still the same. Otherwise another request has saved the chunk in between, and its result stands.

## The step request

`POST`, answered with JSON:

```json
{"phase": "saving", "position": 300, "total": 1054, "running": true}
```

`running` tells the client to send the next step. The client reacts to other answers like this:

| Answer | Reaction |
|---|---|
| Lost connection, 5xx, 408, 429 | Try again after 2 and 5 seconds, then offer to resume |
| Other 4xx, or not such JSON | Open the next page, which knows whether the import is gone or the user is logged out |
| The same, before any step has worked | Offer to resume, because the next page may be the same one and would reload forever |

When `running` is false, the client submits the completion form if the phase is `saved`, and opens the next page otherwise.

## Ownership

An import belongs to an owner, and is only found together with the owner. An ID alone gives access to nothing.
