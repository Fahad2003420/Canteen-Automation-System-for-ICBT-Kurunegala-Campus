import pandas as pd
import mysql.connector
from flask import Flask, render_template, request, jsonify
from joblib import load
import numpy as np

app = Flask(__name__)

# Database configuration
DB_CONFIG = {
    'host': 'localhost',
    'user': 'your_username',  # Replace with your MySQL username
    'password': 'your_password',  # Replace with your MySQL password
    'database': 'your_database'  # Replace with your database name
}

# Load dataset
df = pd.read_csv("Food and Calories - Sheet1.csv")

# Clean data
df['Calories'] = df['Calories'].str.replace(' cal', '').astype(float)
df['FoodServing'] = df['Food'] + " - " + df['Serving']

# Load model (assuming already trained and saved)
try:
    model = load("random_forest_model.joblib")
except:
    print("Warning: Model file not found. Please ensure random_forest_model.joblib exists.")
    model = None

def preprocess_features(selected_foods):
    """
    Convert list of selected food-serving strings to model input feature vector.
    This is a placeholder: fill this with your exact feature extraction logic.
    """
    # Example: Create feature vectors based on the selected foods
    feature_vectors = []
    
    for food in selected_foods:
        # Find the food in our dataset
        matching_rows = df[df['FoodServing'].str.contains(food.split(' - ')[0], case=False, na=False)]
        
        if not matching_rows.empty:
            # Use the calories from the dataset as a simple feature
            calories = matching_rows.iloc[0]['Calories']
            # Create a simple feature vector (you should implement proper feature extraction here)
            feature_vector = np.zeros(490)  # Adjust size based on your model
            feature_vector[0] = calories  # Simple example
            feature_vectors.append(feature_vector)
        else:
            # Default feature vector for unknown foods
            feature_vectors.append(np.zeros(490))
    
    return np.array(feature_vectors)

def get_db_connection():
    """Get database connection"""
    try:
        conn = mysql.connector.connect(**DB_CONFIG)
        return conn
    except mysql.connector.Error as e:
        print(f"Database connection error: {e}")
        return None

def save_recipe_to_db(food_id, recipe, calories, health_status='healthy'):
    """Save recipe to database"""
    conn = get_db_connection()
    if not conn:
        return False
    
    try:
        cursor = conn.cursor()
        query = """
        INSERT INTO recipe (food_id, recipe, calories, health_status, status) 
        VALUES (%s, %s, %s, %s, 'show')
        ON DUPLICATE KEY UPDATE 
        recipe = VALUES(recipe), 
        calories = VALUES(calories), 
        health_status = VALUES(health_status)
        """
        cursor.execute(query, (food_id, recipe, calories, health_status))
        conn.commit()
        return True
    except mysql.connector.Error as e:
        print(f"Database error: {e}")
        return False
    finally:
        if conn.is_connected():
            cursor.close()
            conn.close()

@app.route('/')
def home():
    foods = df['FoodServing'].tolist()
    return render_template('index.html', foods=foods)

@app.route('/predict', methods=['POST'])
def predict():
    data = request.json
    selected_foods = data.get('foods', [])  # list of selected food-serving strings

    if not selected_foods:
        return jsonify({'error': 'No foods selected'}), 400

    # Prepare response list with ingredient and predicted calories
    response = []
    total_calories = 0
    
    for food in selected_foods:
        # Try to find exact match in dataset first
        exact_matches = df[df['FoodServing'].str.lower() == food.lower()]
        
        if not exact_matches.empty:
            # Use dataset calories for exact match
            cal = exact_matches.iloc[0]['Calories']
        else:
            # Try partial match
            partial_matches = df[df['FoodServing'].str.contains(food.split('-')[0].strip(), case=False, na=False)]
            
            if not partial_matches.empty:
                cal = partial_matches.iloc[0]['Calories']
            elif model is not None:
                # Use model prediction as fallback
                try:
                    X = preprocess_features([food])
                    pred = model.predict(X)
                    cal = pred[0]
                except:
                    cal = 100  # Default fallback
            else:
                cal = 100  # Default fallback when no model
        
        cal_rounded = round(float(cal), 2)
        response.append({'food': food, 'calories': cal_rounded})
        total_calories += cal_rounded

    return jsonify({'ingredients': response, 'total_calories': round(total_calories, 2)})

@app.route('/search', methods=['GET'])
def search():
    query = request.args.get('q', '').lower()
    results = [fs for fs in df['FoodServing'].tolist() if query in fs.lower()]
    return jsonify(results[:10])

@app.route('/save-recipe', methods=['POST'])
def save_recipe():
    """API endpoint to save recipe from external PHP application"""
    data = request.json
    
    food_id = data.get('food_id')
    recipe = data.get('recipe', '')
    calories = data.get('calories', 0)
    health_status = data.get('health_status', 'healthy')
    
    if not food_id:
        return jsonify({'success': False, 'message': 'Food ID is required'}), 400
    
    success = save_recipe_to_db(food_id, recipe, calories, health_status)
    
    if success:
        return jsonify({'success': True, 'message': 'Recipe saved successfully'})
    else:
        return jsonify({'success': False, 'message': 'Failed to save recipe'}), 500

# CORS support for cross-origin requests from PHP
@app.after_request
def after_request(response):
    response.headers.add('Access-Control-Allow-Origin', '*')
    response.headers.add('Access-Control-Allow-Headers', 'Content-Type,Authorization')
    response.headers.add('Access-Control-Allow-Methods', 'GET,PUT,POST,DELETE,OPTIONS')
    return response

if __name__ == "__main__":
    app.run(debug=True, host='127.0.0.1', port=5000)
