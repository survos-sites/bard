import './stimulus_bootstrap.js';
/*
 * Welcome to your app's main JavaScript file!
 *
 * This file will be included onto the page via the importmap() Twig function,
 * which should already be in your base.html.twig.
 */
import './styles/app.css';

import '@tabler/core';
import '@tabler/core/dist/css/tabler.min.css';

document.addEventListener('click', event => {
    const play = event.target.closest('[data-read-intro]');
    if (!play) return;
    if (!window.speechSynthesis) {
        play.textContent = 'Speech unavailable in this browser';
        return;
    }
    speechSynthesis.cancel();
    const intro = new SpeechSynthesisUtterance(play.dataset.readIntro);
    intro.lang = 'en-GB';
    speechSynthesis.speak(intro);
});
