import { Controller } from '@hotwired/stimulus';
import { record } from '../recording.js';

/**
 * Stops the episode to ask the hosts a question with the microphone, plays their answer,
 * then goes on with the episode where it was.
 *
 * @target episode   The episode's <audio> element.
 * @target button    Starts the recording, then stops and sends it.
 * @target status    Where the listener reads what happens.
 * @target exchange  The question and the answer, hidden until there is one.
 * @target question  What the hosts heard.
 * @target lines     What they answer, one paragraph per line.
 * @target answer    The <audio> element of the answer.
 * @action toggle    Records, then sends.
 * @action hush      Stops the answer, when the listener starts the episode again.
 * @action resume    Goes on with the episode, when the answer ends.
 */
export default class extends Controller {
    static targets = ['episode', 'button', 'status', 'exchange', 'question', 'lines', 'answer'];
    static values = {
        url: String,
        token: String,
        maxSeconds: { type: Number, default: 30 },
    };

    #label;
    #recording = null;
    #wasPlaying = false;

    connect() {
        this.#label = this.buttonTarget.textContent;
    }

    disconnect() {
        this.#recording?.stop();
    }

    async toggle() {
        if (this.#recording) {
            this.#recording.stop();

            return;
        }

        this.#wasPlaying = !this.episodeTarget.paused;
        this.episodeTarget.pause();
        this.answerTarget.pause();
        try {
            this.#recording = await record(this.maxSecondsValue);
        } catch {
            this.#say('The microphone is not available.');

            return;
        }

        this.buttonTarget.textContent = 'Stop and ask';
        this.#say('The hosts are all ears… ask your question.');
        const file = await this.#recording.file;
        this.#recording = null;
        this.buttonTarget.textContent = this.#label;
        if (this.element.isConnected) {
            await this.#ask(file);
        }
    }

    hush() {
        this.answerTarget.pause();
    }

    resume() {
        if (this.#wasPlaying) {
            this.episodeTarget.play();
        }
    }

    async #ask(audio) {
        this.buttonTarget.disabled = true;
        this.#say('The hosts are thinking…');

        const form = new FormData();
        form.append('audio', audio);
        form.append('at', this.episodeTarget.currentTime);
        form.append('token', this.tokenValue);

        try {
            const response = await fetch(this.urlValue, { method: 'POST', body: form });
            const data = await response.json();
            if (response.ok) {
                await this.#play(data);
            } else {
                this.#say(data.error ?? data.detail ?? 'Sorry, that did not work.');
            }
        } catch {
            this.#say('Sorry, that did not work.');
        } finally {
            this.buttonTarget.disabled = false;
        }
    }

    async #play({ question, lines, audio }) {
        this.questionTarget.textContent = question;
        this.linesTarget.replaceChildren(...lines.map(({ host, text }) => {
            const line = document.createElement('p');
            const name = document.createElement('strong');
            name.textContent = host;
            line.append(name, ` ${text}`);

            return line;
        }));
        this.exchangeTarget.hidden = false;
        this.answerTarget.src = audio;

        // the listener went back to the episode without waiting: the answer is there to play
        if (!this.episodeTarget.paused) {
            this.#say('The hosts have answered.');

            return;
        }
        try {
            await this.answerTarget.play();
            this.#say('');
        } catch {
            // Safari only plays right after a click
            this.#say('The hosts have answered: press play to listen.');
        }
    }

    #say(text) {
        this.statusTarget.textContent = text;
    }
}
