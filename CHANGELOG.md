# Changelog

What changes for the people who use Podcast Studio, in the format of [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). There is no numbered release yet.

## Unreleased

### Added

- Series: a draft prepared on schedule, from the news of a feed or a web search, that waits in the studio for its review (`app.series`, `make worker`, `app:series:draft`).
- "Interrupt the hosts": a listener stops an episode, asks a question by voice, and the hosts answer it aloud from the sources before the episode goes on. Limited to 10 answers per hour and per IP address (`ANSWERS_PER_HOUR`).
- The studio lists the drafts, to go on with one or delete it.
- A line of a draft can be edited by hand, its words and its emotion, in the studio or with the `edit_line` MCP tool.
- During the review, ▶ plays a line with its host's voice. Lines already voiced are kept for 30 days and not voiced again.
- Contribution guide, security policy, issue and pull request templates.

### Fixed

- Two changes made to a draft at the same time no longer overwrite each other: the second one is refused.
- A voice server that cannot be reached is told to the editor instead of ending in an error page.
- When a line is refused, the other lines of the episode are not all voiced again.

### Security

- Symfony 8.1.15, Twig 3.32.1 and Symfony UX 3.9.1, which fix known vulnerabilities. Run `composer install` after pulling. The dependencies are now audited every week.
