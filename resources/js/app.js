import './bootstrap';
import { initHeader } from './header';
import { initAccessibility } from './accessibility';
import { initChatbot } from './chatbot';
import { initPasswordToggles } from './password-toggle';
import { initReadMore } from './read-more';
import { initArticle } from './article';
import { initServicesFilter } from './services-filter';
import { initReveal } from './reveal';
import { initHeroVideo } from './hero-video';
import { initExplore } from './explore';

initHeader();
// Before the effects below, so a saved "reduce motion" preference is already applied.
initAccessibility();
initChatbot();
initPasswordToggles();
initReadMore();
initArticle();
initServicesFilter();
initReveal();
initHeroVideo();
initExplore();
