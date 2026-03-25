<div class="transactions-card">

    <div class="transactions-header">

        <div class="tabs">
            <button class="tab active">All Transactions</button>
            <button class="tab">Incoming</button>
            <button class="tab">Expenses</button>
        </div>

        <div class="actions">
            <select class="select">
                <option>Last 7 days</option>
                <option>Last 30 days</option>
            </select>

            <select class="select">
                <option>Currency</option>
            </select>

            <button class="export-btn">Export .CSV</button>
        </div>

    </div>


    <div class="table-wrapper">

        <table class="transaction-table">

            <thead>
                <tr>
                    <th>Date</th>
                    <th>Transaction</th>
                    <th>Method</th>
                    <th>Amount</th>
                    <th>Status</th>
                </tr>
            </thead>

            <tbody>

                <tr>
                    <td>09/25/24 - 18:45</td>
                    <td>Spotify Monthly Subscription</td>
                    <td>
                        <div class="card-method">
                            <img src="https://upload.wikimedia.org/wikipedia/commons/0/04/Mastercard-logo.png">
                            **** 4756
                        </div>
                    </td>
                    <td class="amount negative">-$7.00</td>
                    <td><span class="status pending">In-Progress</span></td>
                </tr>

                <tr>
                    <td>09/25/24 - 12:23</td>
                    <td>Floyd Miles Money Transfer</td>
                    <td>
                        <div class="card-method">
                            <img src="https://upload.wikimedia.org/wikipedia/commons/0/04/Mastercard-logo.png">
                            **** 5345
                        </div>
                    </td>
                    <td class="amount positive">+$1,784.00</td>
                    <td><span class="status success">Completed</span></td>
                </tr>

                <tr>
                    <td>09/24/24 - 11:42</td>
                    <td>Figma Monthly Subscription</td>
                    <td>
                        <div class="card-method">
                            <img src="https://upload.wikimedia.org/wikipedia/commons/0/04/Mastercard-logo.png">
                            **** 5345
                        </div>
                    </td>
                    <td class="amount negative">-$36.00</td>
                    <td><span class="status success">Completed</span></td>
                </tr>

                <tr>
                    <td>09/23/24 - 08:34</td>
                    <td>Beyond Grocery Store</td>
                    <td>
                        <div class="card-method">
                            <img src="https://upload.wikimedia.org/wikipedia/commons/0/04/Mastercard-logo.png">
                            **** 5345
                        </div>
                    </td>
                    <td class="amount negative">-$206.34</td>
                    <td><span class="status success">Completed</span></td>
                </tr>

            </tbody>

        </table>

    </div>

</div>