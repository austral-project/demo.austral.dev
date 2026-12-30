/*
 * This file is part of the demo.austral.dev project.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { Hook, RequestHook } from "@austral/design";

/**
 * navigation
 * The links to the other pages of the site are loaded by the module ReloadTrigger of the design system. This script gives it
 * the links of the page, and leaves the errors 4xx to the browser.
 *
 * @return {void}
 */
export default function navigation()
{
  Hook.register("page.init.start", prepare);
  // Page not found, access refused...: the page of the server, as without AJAX
  RequestHook.register("request.response", ({ request, fetchResponse }) => {
    if (fetchResponse.status < 400 || fetchResponse.status >= 500)
    {
      return undefined;
    }
    window.location.assign(request.url);

    return false;
  });
}

/**
 * prepare
 * Only the links to a page of the site, in the same language, are loaded in AJAX.
 *
 * @return {void}
 */
function prepare()
{
  const language = `/${document.documentElement.lang}`;
  const current = window.location.pathname + window.location.search;
  document.querySelectorAll("a[href]").forEach((link) => {
    const isPage = link.origin === window.location.origin && (link.pathname === language || link.pathname.startsWith(`${language}/`));
    const isAnchor = link.hash !== "" && link.pathname + link.search === current;
    link.toggleAttribute("data-reload-trigger", isPage && !isAnchor && !link.hasAttribute("download") && link.target !== "_blank");
  });
}
