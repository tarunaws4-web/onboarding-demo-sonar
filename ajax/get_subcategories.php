<?php

$category = $_POST['category'] ?? '';

$subcategories = [

"Automotive" => [
"Auto Parts",
"Car Repair",
"Bike Service",
"Spare Parts",
"Car Accessories"
],

"Bill Payments" => [
"Electricity Bill",
"Water Bill",
"Mobile Recharge",
"DTH Recharge",
"Utility Payments"
],

"Digital Goods" => [
"Software",
"Digital Downloads",
"Online Tools",
"Subscriptions",
"Ebooks"
],

"Ecommerce/Retail" => [
"Clothing",
"Electronics",
"Grocery",
"Home Decor",
"General Store"
],

"Education" => [
"Online Courses",
"Coaching Institute",
"School Fees",
"Training Programs"
],

"Financial Services" => [
"Insurance",
"Loan Services",
"Investment Advisory",
"Tax Consultancy"
],

"Gaming" => [
"Game Credits",
"Online Gaming",
"Esports",
"In-game Purchases"
],

"Healthcare & Medical" => [
"Clinic",
"Pharmacy",
"Hospital",
"Medical Services"
],

"Restaurants & Dining" => [
"Restaurant",
"Food Delivery",
"Cafe",
"Cloud Kitchen"
],

"Travel" => [
"Hotel Booking",
"Flight Booking",
"Tour Packages",
"Travel Agency"
]

];

if(isset($subcategories[$category])){

foreach($subcategories[$category] as $sub){

echo '<option value="'.$sub.'">'.$sub.'</option>';

}

}