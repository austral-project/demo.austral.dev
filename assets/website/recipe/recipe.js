/*
 * This file is part of the demo.austral.dev project.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

const MAX = 20;

// Smallest change of a quantity, by unit
const STEPS = { g: 5, ml: 5, cl: 1, dl: 0.5, kg: 0.05, l: 0.05 };

/**
 * recipe
 * The quantities of the ingredients follow the number of servings. Without script, they are those of the recipe.
 *
 * @return {void}
 */
export default function recipe()
{
  const root = document.querySelector("[data-servings]");
  if (!root || root.dataset.isReady)
  {
    return;
  }
  root.dataset.isReady = "true";
  const base = Number(root.dataset.servings);
  const text = root.querySelector("[data-servings-text]");
  const quantities = [...root.querySelectorAll("[data-quantity]")];
  const format = new Intl.NumberFormat(document.documentElement.lang, { maximumFractionDigits: 2, useGrouping: false });
  let servings = base;

  const update = (change) => {
    servings = Math.min(Math.max(MAX, base), Math.max(1, servings + change));
    text.textContent = servings > 1 ? text.dataset.many.replace("%count%", servings) : text.dataset.one;
    quantities.forEach((element) => {
      element.textContent = format.format(scale(Number(element.dataset.quantity), element.dataset.unit));
    });
  };

  /**
   * scale
   *
   * @param {number} quantity for the servings of the recipe
   * @param {string} unit
   *
   * @return {number} rounded as in a kitchen, never 0
   */
  const scale = (quantity, unit) => {
    if (servings === base)
    {
      return quantity;
    }
    const value = quantity * servings / base;
    const step = value < 20 && STEPS[unit] === 5 ? 1 : STEPS[unit] ?? (unit ? 0.25 : 0.5);

    return Math.max(step, Math.round(value / step) * step);
  };

  root.querySelectorAll("button").forEach((button) => {
    button.hidden = false;
    button.addEventListener("click", () => update(Number(button.value)));
  });
}
