/*
 * This file is part of the demo.austral.dev project.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

import "./website.scss";
import design from "../design/design.js";
import booking from "./booking/booking.js";
import recipeList from "./recipe-list/recipe-list.js";
import recipe from "./recipe/recipe.js";

// Scripts of the site, loaded with "defer". Everything can be read, searched and booked without them.
design(() => {
  booking();
  recipe();
  recipeList();
});
