    <!-- Add/Edit Food Modal -->
    <div id="foodModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="foodModalTitle"><i class="fas fa-plus-circle"></i> Add New Food Item</h2>
                <span class="close" onclick="closeFoodModal()">&times;</span>
            </div>
            <form method="POST" enctype="multipart/form-data" id="addFoodForm">
                <input type="hidden" id="edit_food_id" value="">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="food_name">
                            <i class="fas fa-utensils"></i> Food Name *
                        </label>
                        <input type="text" id="food_name" name="food_name" required 
                               placeholder="Enter food name">
                    </div>

                    <div class="form-group">
                        <label for="price">
                            <i class="fas fa-dollar-sign"></i> Price *
                        </label>
                        <input type="number" id="price" name="price" step="0.01" min="0" required 
                               placeholder="0.00">
                    </div>

                    <div class="form-group">
                        <label for="meal_type">
                            <i class="fas fa-clock"></i> Meal Type *
                        </label>
                        <select id="meal_type" name="meal_type" required>
                            <option value="">Select Meal Type</option>
                            <option value="breakfast">Breakfast</option>
                            <option value="lunch">Lunch</option>
                            <option value="dinner">Dinner</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="food_image">
                            <i class="fas fa-camera"></i> Food Image
                        </label>
                        <input type="file" id="food_image" name="food_image" accept="image/*">
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeFoodModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" name="add_food" class="btn btn-success" id="saveFoodBtn">
                        <i class="fas fa-save"></i> Add Food Item
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Calorie Calculator Modal -->
    <div id="calorieModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-calculator"></i> Food Calorie Calculator</h2>
                <span class="close" onclick="closeCalorieModal()">&times;</span>
            </div>
            <div class="calorie-calculator">
                <input type="hidden" id="current_food_id" value="">
                <h3 id="food_title">Add Recipe for Food</h3>
                
                <label for="food-search">Add Food + Serving:</label>
                <input type="text" id="food-search" placeholder="Start typing food name..." autocomplete="off" />
                <ul id="suggestions"></ul>
                <button id="add-btn" type="button" class="btn btn-primary">Add Ingredient</button>

                <h3>Ingredients in Recipe:</h3>
                <ul id="ingredient-list"></ul>

                <button id="predict-btn" type="button" class="btn btn-success">Calculate Total Calories</button>

                <div id="result"></div>

                <div class="form-group full-width" style="margin-top: 2rem;">
                    <label for="recipe_text">
                        <i class="fas fa-book-open"></i> Recipe Instructions
                    </label>
                    <textarea id="recipe_text" placeholder="Enter recipe instructions here..." rows="4"></textarea>
                </div>

                <div class="form-group">
                    <label for="health_status">
                        <i class="fas fa-heart"></i> Health Status
                    </label>
                    <select id="health_status">
                        <option value="healthy">Healthy</option>
                        <option value="not_healthy">Not Healthy</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeCalorieModal()">Cancel</button>
                <button type="button" class="btn btn-success" onclick="saveRecipe()">Save Recipe & Calories</button>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-exclamation-triangle"></i> Confirm Delete</h2>
                <span class="close" onclick="closeDeleteModal()">&times;</span>
            </div>
            <div class="confirm-dialog">
                <h3>Are you sure?</h3>
                <p id="deleteMessage">This action cannot be undone. This will permanently delete the food item.</p>
                <input type="hidden" id="delete_food_id" value="">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeDeleteModal()">
                    <i class="fas fa-times"></i> Cancel
                </button>
                <button type="button" class="btn btn-danger" onclick="deleteFood()">
                    <i class="fas fa-trash"></i> Yes, Delete
                </button>
            </div>
        </div>
    </div>