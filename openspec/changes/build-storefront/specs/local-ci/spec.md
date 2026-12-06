## ADDED Requirements
### Requirement: Dedicated local validation
CI SHALL use only self-hosted Linux x64 runners with the dedicated dcc-tmsite label and SHALL NOT upload artifacts, caches or SARIF.
#### Scenario: Trusted branch validation
- **WHEN** an authorized maintainer pushes to the configured development branch or dispatches validation
- **THEN** jobs run on matching self-hosted runners or remain queued if none is available.
#### Scenario: External pull request
- **WHEN** an untrusted external pull request is opened
- **THEN** no workflow executes its code on the local runner.
