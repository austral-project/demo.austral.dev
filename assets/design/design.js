/*
 * This file is part of the demo.austral.dev project.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import { Hook, Loader } from "@austral/design";
import navigation from "./navigation/navigation.js";

/**
 * design
 * Starts the design system: its components, and its pages loaded in AJAX (module ReloadTrigger).
 *
 * @param {Function} page the scripts of the content, started on each page
 *
 * @return {void}
 */
export default function design(page)
{
  navigation();
  Hook.register("page.init.end", () => {
    page();
  });
  Loader.initialize();
}
