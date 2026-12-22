/**
 * Records the microphone until `stop()` is called on the result, or for `maxSeconds`.
 *
 * @returns {Promise<{stop: () => void, file: Promise<File>}>} rejected when there is no microphone, or no right to use it
 */
export async function record(maxSeconds) {
    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
    // Safari only records mp4
    const mimeType = ['audio/webm', 'audio/mp4'].find((type) => MediaRecorder.isTypeSupported(type));
    const recorder = new MediaRecorder(stream, mimeType ? { mimeType } : {});
    const chunks = [];
    recorder.addEventListener('dataavailable', (event) => chunks.push(event.data));

    const stop = () => {
        if ('recording' === recorder.state) {
            recorder.stop();
        }
    };
    const timeout = setTimeout(stop, maxSeconds * 1000);
    const file = new Promise((resolve) => recorder.addEventListener('stop', () => {
        clearTimeout(timeout);
        stream.getTracks().forEach((track) => track.stop());
        resolve(new File(chunks, recorder.mimeType.includes('mp4') ? 'question.mp4' : 'question.webm', { type: recorder.mimeType }));
    }));
    recorder.start();

    return { stop, file };
}
