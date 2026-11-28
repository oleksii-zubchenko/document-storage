# Development Decisions and Prompts

This record preserves 34 project prompts in their original wording and order. The accompanying notes explain the technical decisions, implementation changes, and verification results.

The developer set the requirements, implemented the initial components, applied review fixes, and performed manual checks. Codex assisted with code review, selected frontend and Docker changes, and live verification. ChatGPT was also used separately for technical guidance, implementation assistance, and troubleshooting.

## Technical decisions and verification

- **Upload validation:** Files must pass size, content type, and extension checks. The DOCX fixture issue was resolved without allowing generic ZIP or octet-stream uploads.
- **Deletion and event delivery:** Manual and scheduled deletion share a service. The metadata deletion and outbox insert use one transaction. Publisher confirms, checked saves, and bounded backoff support retries with a stable event ID.
- **Deployment and usability:** Docker uses independent configuration and persistent volumes. The frontend fixes cover pagination, keyboard focus, table overflow, and touch-friendly file selection. Authentication was outside the frontend scope.
- **Evidence and limits:** The developer reported 17 passing tests with 84 assertions. Live Docker checks verified upload validation, physical deletion, and RabbitMQ delivery. Desktop Chrome and Edge were tested with mobile and tablet emulation. Native-device behavior and concurrent MySQL worker behavior were outside the verified coverage.

## Chronological prompts

### 1. Project baseline

```text
Check the current project directory and list its root files and folders. Confirm the Laravel and PHP version requirements from composer.json.

Do not modify any files or read the .env file. Only inspect the project structure.
```

The developer requested a read-only project inventory and version baseline. Codex confirmed `php: ^8.2` and `laravel/framework: ^12.0` from Composer. The root listing included the `.env` filename only.

### 2. Document model and migration

```text
I have added the Document Eloquent model and the documents table migration.



Please review the following files:

- app/Models/Document.php
- database/migrations/2026_11_28_103002_create_documents_table.php

Check the following:

- Compatibility with Laravel 12 and PHP 8.2.
- Database column types and constraints.
- Consistency between the model and migration.
- Mass assignment configuration.
- Attribute casting.
- Indexing for efficient expired document queries.
- Potential security and maintainability issues.

The application stores PDF and DOCX files up to 10 MB and automatically deletes them after 24 hours.



Identify actual issues and distinguish required fixes from optional improvements. Avoid unnecessary complexity.



Do not modify any files, run migrations, or access .env secrets. Provide review findings and explain your recommendations.
```

The developer added the model and schema and requested review against the 10 MB and 24-hour requirements. Codex found no required schema changes, confirmed the matching fields and casts, and verified PHP 8.2 syntax. It identified that the upload path must supply server-derived metadata and that the existing `expires_at` index supports range queries.

### 3. Upload validation review

```text
I have implemented StoreDocumentRequest for document upload validation.\
\
Please review:\
\
app/Http/Requests/StoreDocumentRequest.php\
\
The application must accept only PDF and DOCX files with a maximum size of 10 MB. Uploads will be performed asynchronously using jQuery AJAX.\
\
Check the following:\
\
\- Compatibility with Laravel 12 and PHP 8.2.\
\- Correctness of the validation rules.\
\- MIME type detection for real PDF and DOCX files.\
\- Potential validation bypasses.\
\- Consistency between file content and extension.\
\- Maximum file size validation.\
\- JSON validation responses for AJAX requests.\
\- Custom validation messages.\
\- PHP upload_max_filesize and post_max_size requirements.\
\
Identify actual issues and distinguish required fixes from optional improvements.\
\
Keep the implementation simple and maintainable. Explain the reasoning behind your recommendations.\
\
Do not modify any files, install dependencies, or access .env secrets.
```

Codex found that the two independent MIME and extension allowlists could both pass a PDF named `.docx`. It recommended an explicit match, keeping server-side MIME detection, aligning PHP request limits, and using JSON negotiation for AJAX. It suggested size validation before MIME detection as a small improvement.

### 4. Extension and size rule follow-up

```text
I've added the extension check and moved the size validation before MIME detection. Can you review these changes? Don't modify the file yet.
```

The developer accepted both validation changes. Codex verified their order and that `bail` prevents the match closure from running after earlier failures. PHP 8.2 syntax passed. Real-file MIME behavior on the upload host was still unverified at this point.

### 5. Upload storage and metadata

```text
I've implemented the store() method in DocumentService. Can you review the file storage, metadata creation, and error handling? I'm particularly concerned about keeping the database and filesystem consistent if something fails.\
\
Don't change the code yet.
```

The developer implemented file storage and metadata creation. Codex found that the compensating delete could return `false` silently and recommended logging its failure while rethrowing the original exception. It also described the orphan window between the file write and the metadata insert.

### 6. Cleanup exception preservation

```text
I've updated the cleanup error handling. Does it look correct now? Check that the original exception is preserved.
```

The developer added cleanup error handling. Codex found that the fallback logger could still throw and mask the original exception, so it recommended guarding logging as well.

### 7. Final upload cleanup review

```text
I've handled the logging failure as well. Can you check the final version of store()?
```

The developer guarded the logging failure. Codex confirmed that cleanup success, a `false` return, a deletion exception, and a logging exception all preserve the same original exception instance. This was a control-flow review and syntax check.

### 8. Concurrent deletion review

```text
I've added the delete() method. Can you check the transaction, row locking, and error handling? I want to avoid issues when manual and automatic deletion happen at the same time. Don't change the code yet.
```

Codex reviewed the transaction and primary-key row lock. Both the manual and scheduled caller need to use the service. A filesystem error rolls back the row change, and retrying can clear a stale row when the file is already missing. Codex noted the SQLite locking caveat before the developer later confirmed MySQL 8.4.

### 9. Controller integration

```text
I've added DocumentController. Can you review the dependency injection, controller methods, JSON responses, and integration with DocumentService? Let me know if anything needs fixing before I add the routes. Don't change the code yet.
```

Codex verified service injection, validated upload handoff, and the `201` metadata response. It identified missing views at that stage and explained how a scheduled deletion can lead to `404` before binding or an already-deleted response after binding. It flagged the global list and delete access for the developer to consider when exposing the app.

### 10. RabbitMQ publisher review

```text
I've added RabbitMQService. Can you check the message publishing, publisher confirms, error handling and connection cleanup? Is this implementation reliable enough for our project? Don't change anything yet.
```

Codex identified two publisher issues. A broker could acknowledge an unroutable message without `mandatory` and a return listener, and channel or connection close errors could mask the publishing result. It also distinguished best-effort publication from durable event capture through an outbox.

### 11. Mandatory publishing and cleanup follow-up

```text
I've fixed both issues. Can you check if mandatory publishing and connection cleanup now work correctly? Don't modify the code.
```

The developer fixed both publisher issues. Codex verified mandatory publication, return and NACK handling, and independent guarded cleanup. This was a source review against the installed library and PHP syntax validation. A live broker test came later.

### 12. Outbox schema

```text
I've added the OutboxMessage model and migration.\
\
Please review the schema, casts, indexes and retry fields. Is this structure sufficient for reliable event publishing with retries and duplicate detection?\
\
Don't change anything yet.
```

Codex confirmed that the JSON payload cast, stable unique UUID, attempt counter, availability and publish timestamps, and compound index were sufficient for the intended at-least-once workflow. It recommended writing the outbox row in the deletion transaction and carrying the same event ID through retries for consumer deduplication.

### 13. Transactional deletion event

```text
I've integrated OutboxMessage into DocumentService::delete().\
\
Check the transaction, event payload and what happens if file or database deletion fails. Are there any consistency issues?\
\
Review only, don't change the code.
```

The developer integrated the outbox into the delete transaction. Codex found that a metadata delete failure after unlinking could leave a row pointing to a missing file. It recommended deleting metadata before unlinking, within the same transaction. The payload used a stable ID and included the deletion reason.

### 14. Deletion order follow-up

```text
I've changed the deletion order as you suggested. Can you check it again? Review only.
```

The developer accepted the new order. Codex confirmed that outbox or metadata statement failures leave the file intact and storage failures roll back the database changes. A rollback after a successful unlink can still leave a stale row for retry.

### 15. Outbox publisher retries and locks

```text
Review app/Services/OutboxPublisher.php, specifically the publishPending() method. Check row locking, retry logic, exponential backoff and transaction handling. Identify any necessary fixes. Don't modify any files.
```

Codex confirmed the eligibility recheck inside the transaction and the exponential backoff capped at one hour. It flagged unchecked `save()` return values and explained that a broker ACK followed by a database failure can produce a duplicate. It recommended keeping automatic database transaction retries away from the publish call.

### 16. MySQL locking and save checks

```text
I've added return value checks to both save() calls. We're using MySQL 8.4, not SQLite. Please confirm the updated implementation. Review only.
```

The developer checked both saves and confirmed MySQL 8.4 as the deployment database. Codex verified the `FOR UPDATE` compilation for MySQL and the updated save handling. It did not run a concurrent MySQL test.

### 17. Integrated backend review

```text
Review all current uncommitted backend changes, including RabbitMQService, Transactional Outbox, OutboxPublisher, both Artisan commands and Laravel Scheduler.\
\
Check their integration, error handling, data consistency and compatibility with Laravel 12, PHP 8.2 and MySQL 8.4.\
\
Focus on actual bugs and missing requirements. Avoid unnecessary complexity. Don't modify any files or access .env secrets.
```

Codex traced both Artisan commands and the scheduler. It found that `outbox:publish` returned success even if every message failed. It recommended separate counts and a nonzero failure exit, and flagged the need for a scheduler runner and an external notification consumer if email delivery was required.

### 18. Publish command reporting

```text
I've updated OutboxPublisher and PublishOutboxMessages to report both published and failed counts and return a failure exit code when publishing fails. Please confirm the fix. Review only.
```

The developer implemented the result counts and exit code. Codex verified that only committed outcomes contribute to the counts, skipped rows are excluded, and a failed publish returns exit code 1.

### 19. Frontend review

```text
I've finished the frontend and manually tested PDF/DOCX uploads, upload progress, document listing, deletion and invalid file handling.\
\
Review the frontend implementation, including Blade templates, jQuery AJAX, Bootstrap, Vite, validation, error handling, security and pagination.\
\
Identify actual issues and separate required fixes from optional improvements. Avoid unnecessary complexity.\
\
Don't modify any files yet.
```

The developer reported manual browser checks. Codex found that the modal markup could precede the doctype and that a stale page URL could hide access to surviving documents. It also suggested deterministic ordering for tied timestamps and visible keyboard focus on the file picker.

### 20. Initial frontend fixes

```text
Please implement both required fixes and both optional improvements from your review.\
\
Keep the existing architecture and UI. Do not introduce authentication or unrelated changes.\
\
After implementation, show the changed files, explain each fix, and run PHP syntax checks and the Vite production build.\
\
Do not commit or push anything.
```

The developer accepted all four changes and explicitly excluded authentication from this implementation. Codex moved the modal inside the layout, added an out-of-range redirect and ID tie-breaker, and added the Choose file focus outline. PHP syntax checks and the Vite production build passed.

### 21. DOCX fixture investigation

```text
The DOCX upload test fails with HTTP 422. PHP detects tests/Fixtures/document.docx as application/octet-stream and guessExtension() returns bin.\
\
However, uploading a real DOCX through the browser worked earlier.\
\
Please investigate the fixture, MIME detection and test implementation. Suggest a reliable fix without weakening file validation.\
\
Don't modify anything yet.
```

Codex reproduced `application/octet-stream` and `bin` on the original fixture despite finding the expected Word package entries and relationships. It recommended a known-good synthetic DOCX fixture verified with the test runtime, while retaining actual content validation. Broadly allowing ZIP or octet-stream was ruled out because it would admit unrelated files.

### 22. Final project review

```text
The implementation is complete, and all 17 automated tests pass with 84 assertions.\
\
Perform a final review of the entire project, including backend, frontend, database schema, file validation, security, RabbitMQ, transactional outbox, scheduler, error handling and automated tests.\
\
Check for bugs, security vulnerabilities, edge cases, unnecessary complexity and deployment issues.\
\
Separate critical issues, required fixes and optional improvements. Also identify any gaps in test coverage.\
\
Do not modify files, access .env secrets, commit or push anything.
```

The developer reported 17 passing tests and 84 assertions. Codex verified PHP syntax for 42 files, JavaScript syntax, and the replacement fixture's DOCX detection. The review identified deployment conditions and gaps in MySQL concurrency, failure compensation, real broker testing, exit-code assertions, and pagination and validation regressions. Codex did not rerun the suite during this review.

### 23. Docker architecture proposal

```text
Docker Desktop and Docker Compose are now installed and working.\
\
Review the project and propose a minimal Docker setup with PHP 8.2, Apache, MySQL 8.4, RabbitMQ, Vite production assets and a separate Laravel scheduler service.\
\
Ensure persistent shared storage, database readiness, upload limits, dedicated RabbitMQ credentials and compatibility with the existing OpenServer setup.\
\
Keep Docker configuration separate from the existing local .env file.\
\
List the required files and explain your approach. Do not modify anything yet.
```

Codex proposed one shared PHP/Apache image, Apache and scheduler services, healthy MySQL followed by a one-shot migration, internal RabbitMQ, Vite assets built into the image, and named volumes. A separate `.env.docker` and loopback web port allow OpenServer and Docker to coexist.

### 24. Docker implementation

```text
I agree with the proposed Docker architecture. Implement it.\
\
Keep the existing application code and OpenServer configuration unchanged. Make sure secrets and local runtime files are excluded from Git and Docker images.\
\
For now, don't update README.md, start containers, commit or push anything.\
\
Show me the created files and explain the configuration.
```

The developer approved the Docker proposal and deferred README updates and container startup. Codex added the Compose and image configuration, Apache and PHP configuration, Docker environment template, and exclusions. Compose configuration and ignore rules were checked before any container startup.

### 25. MySQL health-check diagnosis

```text
MySQL starts successfully, but the health check fails with ERROR 1130 (HY000): Host '127.0.0.1' is not allowed to connect to this MySQL server.\
\
Docker crashed during the initial startup because of low disk space. I've moved Docker storage to drive D, and the engine is working again.\
\
Please check compose.yaml and the MySQL health check. Determine whether this is a configuration issue or an incomplete database initialization.\
\
Don't modify files, delete volumes, or access environment secrets yet.
```

After the developer reported a crash during initialization and a disk relocation, Codex confirmed the unhealthy TCP probe, existing MySQL system directory, and absence of the initialization completion marker in available logs. It kept the application-account TCP probe and proposed read-only socket checks.

### 26. MySQL account and schema verification

```text
Please perform the non-destructive MySQL account and database checks you suggested. Don't expose passwords or hashes, modify files, or delete volumes.
```

The socket checks found no application database or user. The configured root password was rejected while a passwordless local socket login worked. This confirmed partial initial provisioning without exposing passwords or hashes.

### 27. MySQL startup and RabbitMQ recovery

```text
I recreated only the MySQL volume.\
\
MySQL is still initializing after 3 minutes, and the health check fails with ERROR 2003 (connection refused).\
\
RabbitMQ is restarting with "Too short cookie string".\
\
Please inspect both containers, their logs, volumes, health checks and Docker resource usage.\
\
Fix any confirmed Docker configuration issues. Preserve the application code and OpenServer setup. Ask before deleting any volumes, and don't expose secrets.
```

The developer recreated the MySQL volume. Codex observed that fresh initialization took nearly eight minutes and the application probe passed after final startup. It increased the configured health-check grace period to 10 minutes. It found and securely replaced a zero-byte RabbitMQ cookie, restarted the broker, and confirmed both services healthy without deleting volumes.

### 28. Live upload validation

```text
The application is now running in Docker. I've manually verified PDF and DOCX uploads, both pages, the deletion modal and manual deletion.\
\
Please run actual HTTP requests against the running application to verify file validation:\
\
\- Valid PDF and DOCX files.\
\- Unsupported file types.\
\- Incorrect file extensions.\
\- Files larger than 10 MB.\
\- Missing file.\
\
Report the expected and actual HTTP status codes and validation messages.\
\
Use synthetic test files and clean up only your test data afterward. Don't modify the application code or existing documents.
```

Codex sent seven multipart requests to the live Docker app using synthetic uploads. PDF and DOCX returned `201`. Unsupported type, two extension mismatch cases, an upload one byte over 10 MiB, and a missing file returned `422` with the expected messages. Codex verified cleanup of the two successful test uploads without generating deletion events.

### 29. Live deletion and message delivery

```text
Now verify the complete document deletion lifecycle in Docker.\
\
Test manual deletion, automatic expiration through the running scheduler, physical file removal, outbox records and actual RabbitMQ message delivery.\
\
Use synthetic test documents. Don't modify application code or existing documents. Report the actual results.
```

Codex uploaded two synthetic documents, deleted one by HTTP (`200`), and backdated the other so the running scheduler expired it. Both database rows and physical files disappeared. Each produced one outbox event published on its first attempt. Codex received and acknowledged both matching messages from RabbitMQ, requeued unrelated deliveries, and removed the synthetic outbox rows.

### 30. Responsive and cross-browser review

```text
Review and test the frontend for responsive design and cross-browser compatibility.\
\
Check Android, iPhone, tablets and desktop layouts, including Chrome, Safari, Firefox, Edge and Samsung Internet.\
\
Pay special attention to:\
\- Mobile file selection and upload.\
\- Drag-and-drop fallback on touch devices.\
\- Responsive document tables.\
\- Delete confirmation modal.\
\- Touch interactions.\
\- AJAX requests and validation messages.\
\- Horizontal overflow and layout issues.\
\
Use browser automation and mobile emulation where available. Clearly distinguish actual browser tests from code review and emulation.\
\
Report confirmed issues and recommended fixes. Don't modify anything yet.
```

Desktop Chrome and Edge automation covered desktop plus phone and tablet emulation, file selection, live AJAX `422`, modal dismissal, and table overflow. Both browsers reproduced lost focus after modal dismissal. Codex also recommended a conditional scroll hint and file-picker-first copy for touch. No native mobile, Safari, Firefox, or Samsung Internet results were claimed.

### 31. Responsive and accessibility improvements

```text
Implement all three improvements:\
\
\- Restore focus to the Delete button after closing the modal, if the button still exists.\
\- Add a horizontal scrolling hint when the document table overflows.\
\- Prioritize Choose file over drag-and-drop on touch devices.\
\
Keep the existing design and backend logic unchanged.\
\
Rebuild the frontend assets and Docker image, then retest the changes in Chrome and Edge using desktop and mobile emulation.\
\
Don't commit or push anything yet.
```

The developer accepted all three improvements. Codex restored focus to a connected trigger, added a resize-aware scroll hint, and changed the upload instructions for touch. The Vite and Docker builds passed. Chrome and Edge desktop and emulated touch retests passed the new behavior and the live invalid upload check.

### 32. Project README

```text
Prepare a professional README.md based on our completed implementation and actual test results.\
\
Include project features, technology stack, architecture, Docker setup, manual installation, environment configuration, scheduler, RabbitMQ, transactional outbox, testing and known limitations.\
\
Make Docker the recommended installation method and provide complete copy-paste startup commands, including secure credential generation.\
\
Document the actual browser testing coverage and distinguish mobile emulation from native device testing.\
\
Keep it concise, professional and technically accurate. Don't invent test results or claim production readiness.\
\
Modify only README.md. Don't commit or push yet.
```

Codex documented the architecture, Docker-first and manual installation, scheduler, RabbitMQ, outbox, test evidence, and limitations. It validated the PowerShell credential block with temporary values and kept the reported automated result distinct from live verification.

### 33. Bash setup and project map

```text
The README looks good.\
\
Please add a Bash-based Docker setup for Linux and macOS, a concise project structure section, and a link to AI_PROMPTS.md.\
\
Verify that all documented commands, retry intervals and architecture descriptions match the actual implementation.\
\
Keep the README concise. Modify only README.md. Don't commit or push yet.
```

Codex added a Bash alternative and project map, and linked to the planned prompt archive. Git Bash and OpenSSL validation verified generation and preservation of an existing environment. Compose accepted the generated configuration, the live scheduler listed both minute-based jobs, and the source formula confirmed 1, 2, 4, 8, 16, 32, and 60-minute retry delays.

### 34. Prompt archive

```text
Create AI_PROMPTS.md using the available conversation history from this project.\
\
Include:\
\
\- The original prompts used during development, in chronological order.\
\- The purpose and reasoning behind each major prompt.\
\- AI recommendations and identified issues.\
\- Accepted and rejected recommendations.\
\- Implementation decisions and their rationale.\
\- Debugging, testing and verification results.\
\- The contributions of the developer, ChatGPT and Codex.\
\
Preserve the exact wording of available prompts. Do not invent missing prompts or conversation details.\
\
ChatGPT was also used as a development assistant outside this conversation. I will provide additional context about its contribution separately.\
\
Write the document in professional English.\
\
Remove the pending marker from the AI_PROMPTS.md link in README.md.\
\
Do not modify application code, commit or push anything.
```

This request established the verbatim prompt archive and its technical decision notes.
