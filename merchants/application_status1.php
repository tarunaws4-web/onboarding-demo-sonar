<style>
.app-status-container {
    background: #ffffff;
    border-radius: 28px;
    padding: 20px;
    box-shadow: 0 8px 25px rgba(0,0,0,0.04);
    border: 1px solid #ebebeb;
     transition: .3s ease;
}

.app-status-container:hover{
    margin-top: -10px;
    transition: .3s ease-in-out;
}
/* GRID */
.app-status-grid {
    display: flex;
    gap: 15px;
    /* flex-wrap: wrap; */
    flex-direction: column;
}

/* CARD */
.app-card {
    flex: 1;
    width: 100%;
    background: #ffffff;
    border-radius: 24px;
    padding: 10px 15px;
    display: flex;
    align-items: center;
    gap: 10px;

    border: 1px solid #ebebeb;

    /* SOFT SHADOW */
    box-shadow: 
        0 2px 6px rgba(0,0,0,0.03),
        inset 0 1px 0 rgba(255,255,255,0.6);
}

/* ICON BOX */
.app-icon {
    width: 35px;
    height: 35px;
    border-radius: 10px;
    background: #efe7dd;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* ICON */
.app-icon i {
    font-size: 22px;
    color: #c56a00;
}

/* TEXT */
.app-title {
    font-size: 14px;
    font-weight: 600;
    color: #1f2937;
}

.app-status {
    font-size: 14px;
    color: #6b7280;
}

/* STATUS COLORS */
.success .app-icon i { color: #16a34a; }
.warning .app-icon i { color: #d97706; }
.info .app-icon i { color: #2563eb; }

@media(max-width:768px){
    .app-status-grid {
        flex-direction: column;
    }
}
</style>

<div class="app-status-container">


    <div class="app-status-grid">
        

        <?php
       
        function renderAppCard($title, $value) {

            $status = "Under Review";
            $class = "warning";
            $icon = "bx-time";

            if ($value == "success" || $value == "Verified") {
                $status = "Completed";
                $class = "success";
                $icon = "bx-check-circle";
            } elseif ($value == "Pending") {
                $status = "Pending";
                $class = "info";
                $icon = "bx-loader-circle";
            }
            elseif ($value == "Not Completed") {
                $status = "Not Completed";
                $class = "info";
                $icon = "bx-loader-circle";
            }
             elseif($value == "") {
        $status = "Not Onboarded";
        $class = "info";
        $icon = "bx-time";
        // $icon = "bx-loader-circle";
    }



            echo '
            <div class="app-card '.$class.'">
                
                <div class="app-icon">
                    <i class="bx '.$icon.'"></i>
                </div>

                <div>
                    <div class="app-title">'.$title.'</div>
                    <div class="app-status">'.$status.'</div>
                </div>

            </div>';
        }

        renderAppCard("KYC Verification", $appData['kycverification']);
        renderAppCard("Business Docs", $appData['documentsverification']);
        renderAppCard("Bank Account", $appData['bankverification']);
        ?>

    </div>

</div>