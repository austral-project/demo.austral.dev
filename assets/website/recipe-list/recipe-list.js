/*
 * This file is part of the demo.austral.dev project.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

const DELAY = 400;

// Element that gets the focus once the list is replaced
let focused = null;

/**
 * recipeList
 * The recipes are searched while typing. The filters and the list are replaced (module ReloadTrigger): the focus comes back to the
 * filter, or goes to the first of the recipes added.
 *
 * @return {void}
 */
export default function recipeList()
{
  const list = document.querySelector("[data-recipe-list]");
  if (!list)
  {
    return;
  }
  if (focused)
  {
    list.querySelector(focused)?.focus({ preventScroll: true });
    focused = null;
  }
  if (list.dataset.isReady)
  {
    return;
  }
  list.dataset.isReady = "true";
  let timer = null;
  const form = list.querySelector("[data-recipe-search]");
  form.addEventListener("input", () => {
    clearTimeout(timer);
    timer = setTimeout(() => form.requestSubmit(), DELAY);
  });
  form.addEventListener("submit", () => clearTimeout(timer));
  list.addEventListener("click", (event) => {
    const filter = event.target.closest("[data-filter]");
    const more = event.target.closest("[data-recipe-more]");
    if (filter)
    {
      focused = `[data-filter="${filter.dataset.filter}"]`;
    }
    else if (more)
    {
      focused = `.recipe-cards > :nth-child(${Number(more.dataset.recipeMore) + 1}) a`;
    }
  }, true);
}
