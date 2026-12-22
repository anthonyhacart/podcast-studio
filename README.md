<p align="center"><img src="docs/logo.svg" alt="" width="160"></p>

# Podcast Studio

> Ask your AI assistant for a podcast episode on anything. It gathers the sources, two AI hosts write a sourced dialogue, you review the script in the conversation, and the voiced episode lands in a real podcast feed. Six hosts, each with a voice of their own, to pick the two from. Listeners ask the hosts questions by voice; the hosts remember what they said. No assistant? Do it in the browser, where the hosts can search the web themselves.

Built for the [Symfony AI & MCP Hackathon](https://symfony.com/hackathon) (November 2026). The whole show runs on [Mistral](https://mistral.ai): one API key writes, voices, listens and remembers. Since then the voices can also be [OpenAI's or a model on your machine](#other-voices-openai-or-a-model-on-your-machine). A second, optional key ([Tavily](https://tavily.com)) lets the hosts search the web.

🎬 **Demo video (90 s)**: https://youtu.be/nUSe8Ol_-1w

## Contributions to Symfony AI

Found while building this project:

- [symfony/ai#2873](https://github.com/symfony/ai/pull/2873): Voxtral text to speech in the Mistral bridge (merged).
- [symfony/ai#2894](https://github.com/symfony/ai/pull/2894): the Postgres store's hybrid query no longer drops documents that share no keyword with the query (merged).
- [symfony/ai#2966](https://github.com/symfony/ai/pull/2966): Mistral's moderation models in the Mistral bridge (open).

## Install

Two ways to run it. Both end with a first episode you can listen to **without any API key**: it is replayed from recorded API responses.

### The short way: Docker only

You need [Docker](https://docs.docker.com/get-docker/) and `make`. Nothing else: PHP, Composer and Postgres run in containers.

```bash
git clone https://github.com/anthonyhacart/podcast-studio.git && cd podcast-studio
make install   # builds the image, installs the dependencies, creates the database (a few minutes the first time)
make demo      # makes the first episode from recorded API responses
```

Open http://localhost:8002: the episode is there, with its transcript, chapters and sources.

`make` alone lists the other commands; `make down` stops everything.

### With PHP on your machine: the Symfony CLI

You need PHP 8.4 or later with the `pdo_pgsql` extension, [Composer](https://getcomposer.org), the [Symfony CLI](https://symfony.com/download), and Docker for the database only.

```bash
git clone https://github.com/anthonyhacart/podcast-studio.git && cd podcast-studio
composer install
docker compose up -d database           # Postgres with pgvector, on port 54433
symfony console ai:store:setup archive  # creates the table of the show's memory
symfony serve -d                        # the app, on http://127.0.0.1:8000

# the first episode, from recorded API responses
CASSETTE=fixtures/cassettes/worlds-2026.json symfony console app:episode fixtures/briefs/worlds-2026.json
symfony open:local
```

### Make your own episodes: add the keys

Create a file named `.env.local` at the root of the project (it is never committed):

```dotenv
MISTRAL_API_KEY=
TAVILY_API_KEY=
```

| Key | Needed for | Where to get it |
| --- | --- | --- |
| `MISTRAL_API_KEY` | Everything the hosts do: writing, voices, listening to questions, memory | [console.mistral.ai](https://console.mistral.ai/) |
| `TAVILY_API_KEY` | Optional: lets the hosts search the web for their sources in `/studio` | [tavily.com](https://tavily.com), the free plan is enough |

No restart is needed. Then make an episode [from an MCP client](#use-it-from-an-mcp-client) or [from the browser](#or-from-the-browser).

### Other voices: OpenAI, or a model on your machine

Voxtral speaks by default. `VOICE_ENGINE` in `.env.local` hands the lines to another engine; the writing, the listening and the memory stay on Mistral.

| `VOICE_ENGINE` | Also set | Hosts | Emotions |
| --- | --- | --- | --- |
| `voxtral` (default) | `MISTRAL_API_KEY` | All six | A voice per emotion |
| `openai` | `OPENAI_API_KEY` | All six | One voice per host |
| `local` | `LOCAL_VOICE_URL`, `LOCAL_VOICE_MODEL` | All six | One voice per host |

`local` talks to a server on your machine with the `POST /v1/audio/speech` of OpenAI, that answers MP3: by default [VoiceStudio](https://github.com/debpalash/VoiceStudio) and its KittenTTS voices. Two lines are voiced at a time.

The engines and the voices of each host for each engine are in `config/services.yaml`: a host without a voice for the engine in use sits the episode out.

### If something goes wrong

- **A port is taken**: change `HTTP_PORT` or `POSTGRES_PORT` in `.env`, and the port in `DATABASE_URL` with it.
- **A database error**: check that the database runs (`docker compose ps`), then create its table again with `make db` (Docker only) or `symfony console ai:store:setup archive`.
- **Anything else**: the reason is in `var/log/dev.log`, and in the profiler at `/_profiler`.

## Use it from an MCP client

| Tool | What it does |
| --- | --- |
| `listener_questions` | Lists the questions listeners recorded on the show's page |
| `draft_episode` | Writes the script from a topic, the sources the client gathered and, optionally, listener questions and the two hosts of the episode |
| `revise_episode` | Rewrites it following the editor's instructions |
| `edit_line` | Changes one line to the editor's exact words or to another emotion, without rewriting the rest |
| `publish_episode` | Voices the approved script and publishes it to the feed |
| `search_episodes` | Searches what the hosts said in past episodes, by meaning |

```bash
claude mcp add --transport http podcast-studio http://127.0.0.1:8000/mcp   # Claude Code; port 8002 with Docker only
```

Claude Desktop speaks STDIO: run `bin/console mcp:server` with `APP_DEBUG=0` (with Docker only: `docker compose exec -T -e APP_DEBUG=0 php php bin/console mcp:server`).

Then ask: *"Check the listener questions and make a 2-minute episode about the Worlds final. Look for reliable sources first."* Read the script, ask for changes, approve, listen. Want other voices? *"…with Oliver and Marie as hosts."*

## Or from the browser

No MCP client? Open http://127.0.0.1:8000/studio (port 8002 with Docker only): you are the editor.

1. **Give a topic**, a length, a tone, choose the two hosts, and tick the listener questions to answer.
2. **Choose where the facts come from.** With a `TAVILY_API_KEY`, "Let the hosts search the web for their sources" is ticked: the hosts find up to five pages themselves. Untick it to give your own links, one per line. Either way you can add notes of your own.
3. **Review the script**, each line next to the sources it cites, press ▶ to hear one, "Edit" to change its words or its emotion yourself, and ask for changes until it is right. A line you heard is kept for 30 days: publishing does not voice it, nor pay for it, again.
4. **Record and publish**: the episode lands on the home page and in the feed.

A script you leave for later waits under "Drafts" on the same page, whether it was written there or by an MCP client: open it to go on, or delete it.

The same `Studio` service runs behind the MCP tools and behind these pages; the browser only adds what an MCP client does on its own, finding and reading the sources.

## Series: a draft every week

An episode you make again and again can prepare itself. Describe it under `app.series` in `config/services.yaml`:

```yaml
app.series:
    symfony-weekly:
        topic: 'What is new in Symfony'
        schedule: '0 7 * * 1'          # every Monday at 7:00
        timezone: Europe/Paris
        feed: https://feeds.feedburner.com/symfony/blog
```

With a `feed` (RSS or Atom), each draft is about what is new in it since the last one, and nothing is drafted when nothing is new. Without one, or with `search: true`, the hosts search the web, which needs a `TAVILY_API_KEY`. `minutes`, `tone` and `hosts` are optional.

Then start the worker: `make worker` with Docker only, or `symfony console messenger:consume scheduler_series`. The draft waits in `/studio`: **nothing is ever published without you**.

`bin/console app:series:draft symfony-weekly` prepares a draft right now, and can also be called by your own cron instead of the worker. `bin/console debug:scheduler` tells the next dates.

## Interrupt the hosts

Under each episode, "Interrupt the hosts" pauses it and records your question. The two hosts answer it aloud in a few seconds, from the sources of the episode and knowing what you have heard so far, then the episode goes on. Neither the question nor the answer is kept. To have a question answered in a coming episode instead, record it under "Ask the hosts".

No editor reads these answers before you hear them: the hosts can get a fact wrong. They are limited to 10 per hour and per IP address, `ANSWERS_PER_HOUR` in `.env.local` changes it.

## How the AI is used

**The MCP client is the editor-in-chief, the server is the studio.** The client brings the sources (web search, files) and reviews the script with you; the server owns the show: hosts, rules, voices, memory. In the browser, you are the editor-in-chief, and the server reads the sources for you.

- **A writer agent** turns the brief into a structured script: lines with host, emotion, cited sources, chapters and a summary. Rules in code check it (known hosts, existing sources, length, no "today" in an episode heard later) and send it back once with the problems.
- **A researcher agent**, for an editor who brings no source: it searches the web and picks up to five pages. It only chooses: a pick the search did not return is dropped, and the writer gets the text of the pages, read by the server, not a summary by a model.
- **A responder agent** answers a listener who interrupts an episode: 2 to 4 lines, held to the same rules as a script, asked again once when they break one or when the voices refuse a line.
- **The show remembers.** Published lines are embedded into pgvector. The writer has its own tool, `search_past_episodes`, and decides what to look up, so the hosts refer back instead of repeating themselves.
- **Listeners have a voice.** A question recorded on the page is transcribed and waits for an episode; a host reads it out with the listener's name.
- **A cast to choose from.** Paul and Jane host by default. Four other hosts wait in `config/services.yaml`, and an episode takes any two of the six: Oliver the storyteller and Marie the curious one, with a voice per emotion like Paul and Jane, and Harriet the fact-checker and Howard the old-school broadcaster, who keep one voice, their character being in the persona. The writer only knows the two hosts of the episode, and a script where one of them stays silent is sent back.
- **Voices per emotion.** Each line is voiced with the host's voice for its emotion, all lines at once, then joined in PHP (no ffmpeg). When the voice service's moderation refuses a line, the writer rephrases that line only.
- **Podcast-ready.** RSS feed with transcript (VTT) and chapters (Podcasting 2.0).

A few choices:

- **Facts are checked by the editor** during the review: the MCP client, which gathered the sources, or you in the browser, with the sources linked next to the script. A server-side fact-checking agent was tried and dropped: it flagged faithful paraphrases and missed real errors.
- **Models are pinned**: Mistral's `-latest` aliases can point to older models.
- **Episodes and questions are files** (`var/episodes/`, `var/questions/`); the memory is derived from them: `symfony console ai:store:index archive` rebuilds it.
- **A replay is exact**: with `CASSETTE` set, the clock stops on the recording day and the memory starts empty, so the requests match the recording (`src/Replay/`).

## Run it locally

There is no login: anyone who reaches `/studio` or the MCP endpoint can spend your API keys.

## Symfony AI inside

| Component | Used for |
| --- | --- |
| MCP Bundle + PHP MCP SDK | Six tools, server `instructions` for any client, readable tool errors, HTTP and STDIO |
| AI Bundle, Agent | Three agents, `writer`, `researcher` and `responder` (prompts in `config/prompts/`), each with its toolbox |
| Agent, tools | `search_past_episodes`, the project's own tool (`#[AsTool]`), and the Tavily bridge for the web search; the sources that bridge collects (`include_sources`) limit what the researcher can pick |
| Platform, structured output | `Script`, `Line`, `Findings` and `Answer` DTOs as the agents' response formats |
| Platform, Mistral bridge | Chat (`mistral-medium-2604`), text to speech (`voxtral-mini-tts-3-0`), speech to text (`voxtral-mini-transcribe-3-0`), embeddings (`mistral-embed`) |
| Store, Postgres bridge | The show's memory: a vectorizer, an indexer with a custom loader, pgvector |
| Platform test replay | Cassettes: the demo and the end-to-end tests run without a key |

Also: Symfony UX Toolkit (Bootstrap kit), Stimulus (microphone, chapters), AssetMapper, Clock, Uid, RateLimiter, Scheduler, Serializer, Validator (`#[MapUploadedFile]`), Form (with CSRF protection), and to read the pages given as sources, HttpClient (`NoPrivateNetworkHttpClient`: a link never reaches the private network) and DomCrawler.

## Quality

```bash
make qa        # coding standards, PHPStan (max), tests, including full episodes replayed from cassettes (over MCP and in the browser)
make cassette  # records the cassettes again, live (needs both keys in .env.local)
```

## Contributing

Ideas, bug reports and pull requests are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md). What changed is in the [changelog](CHANGELOG.md).

## License

MIT
