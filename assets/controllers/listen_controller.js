import { Controller } from '@hotwired/stimulus';
import { removeCsrfToken } from './csrf_protection_controller.js';

/**
 * Plays a line of the draft with its host's voice. The form has one submit button per
 * line, whose `formaction` answers the MP3; a line already heard plays again at once.
 *
 * @target form    The form of the buttons, for its CSRF token.
 * @target button  One per line; a toggle once connected, a plain submit button without JavaScript.
 * @target status  One per line, right after its button's line: what happens, for the editor.
 * @action play    On the submit of the form.
 */
export default class extends Controller {
    static targets = ['button', 'form', 'status'];

    #audio = new Audio();
    #clips = new Map();
    #button = null;

    connect() {
        this.#audio.onended = () => this.#stop();
    }

    buttonTargetConnected(button) {
        button.setAttribute('aria-pressed', 'false');
    }

    // the line is being edited: its button leaves with it
    buttonTargetDisconnected(button) {
        if (button === this.#button) {
            this.#stop();
        }
        if (this.#clips.has(button)) {
            URL.revokeObjectURL(this.#clips.get(button));
            this.#clips.delete(button);
        }
    }

    disconnect() {
        this.#stop();
        this.#clips.forEach((url) => URL.revokeObjectURL(url));
        this.#clips.clear();
    }

    async play(event) {
        event.preventDefault();

        const button = event.submitter;
        const playing = button === this.#button;
        this.#stop();
        if (playing) {
            return;
        }

        this.#button = button;
        this.#say(button, '');
        try {
            if (!this.#clips.has(button)) {
                button.setAttribute('aria-busy', 'true');
                this.#say(button, 'Voicing the line…');
                this.#clips.set(button, await this.#voice(button.formAction));
                this.#say(button, '');
            }
        } catch (error) {
            this.#say(button, error.message);
            if (button === this.#button) {
                this.#button = null;
            }

            return;
        } finally {
            button.removeAttribute('aria-busy');
        }

        // the editor stopped it or asked for another line in the meantime
        if (button !== this.#button || !this.element.isConnected) {
            return;
        }

        this.#audio.src = this.#clips.get(button);
        button.setAttribute('aria-pressed', 'true');
        try {
            await this.#audio.play();
        } catch (error) {
            // stopped before it started: nothing to tell
            if ('AbortError' === error.name) {
                return;
            }
            this.#stop();
            // Safari only plays right after a click: the clip is there for the next one
            this.#say(button, 'NotAllowedError' === error.name ? 'Ready: press again to listen.' : 'This browser could not play the line.');
        }
    }

    async #voice(url) {
        let response;
        try {
            response = await fetch(url, { method: 'POST', body: new FormData(this.formTarget), headers: { Accept: 'audio/mpeg, application/json' } });
        } catch {
            throw new Error('The studio cannot be reached. Try again in a moment.');
        } finally {
            removeCsrfToken(this.formTarget);
        }

        if (!response.ok) {
            const data = await response.json().catch(() => ({}));
            throw new Error(data.error ?? 'Sorry, that did not work.');
        }

        return URL.createObjectURL(await response.blob());
    }

    #stop() {
        this.#audio.pause();
        this.#button?.setAttribute('aria-pressed', 'false');
        this.#button = null;
    }

    #say(button, text) {
        this.statusTargets.find((status) => status.id === button.getAttribute('aria-describedby'))?.replaceChildren(text);
    }
}
