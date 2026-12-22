import { Controller } from '@hotwired/stimulus';
import { record } from '../recording.js';

/**
 * Records a question with the microphone, up to `maxSeconds`, then posts it to `url`
 * with the listener's name, and tells what the hosts heard.
 *
 * @target button  Starts the recording, then stops and sends it.
 * @target name    The listener's name, optional.
 * @target status  Where the listener reads what happens.
 */
export default class extends Controller {
    static targets = ['button', 'name', 'status'];
    static values = {
        url: String,
        maxSeconds: { type: Number, default: 60 },
    };

    #recording = null;

    async toggle() {
        if (this.#recording) {
            this.#recording.stop();

            return;
        }

        try {
            this.#recording = await record(this.maxSecondsValue);
        } catch {
            this.#say('The microphone is not available.');

            return;
        }

        this.buttonTarget.textContent = 'Stop and send';
        this.#say('Recording… ask your question.');
        const file = await this.#recording.file;
        this.#recording = null;
        await this.#send(file);
    }

    async #send(audio) {
        this.buttonTarget.disabled = true;
        this.buttonTarget.textContent = 'Record a question';
        this.#say('The hosts are listening…');

        const form = new FormData();
        form.append('audio', audio);
        form.append('name', this.nameTarget.value);

        try {
            const response = await fetch(this.urlValue, { method: 'POST', body: form });
            const data = await response.json();
            this.#say(response.ok ? `Thanks! The hosts heard: “${data.question}”` : (data.error ?? data.detail ?? 'Sorry, that did not work.'));
        } catch {
            this.#say('Sorry, that did not work.');
        }

        this.buttonTarget.disabled = false;
    }

    #say(text) {
        this.statusTarget.textContent = text;
    }
}
