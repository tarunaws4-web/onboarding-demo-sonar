const fs = require('fs');
const {
  Document, Packer, Paragraph, TextRun, Table, TableRow, TableCell,
  Header, Footer, AlignmentType, LevelFormat, HeadingLevel, BorderStyle,
  WidthType, ShadingType, VerticalAlign, PageNumber, PageBreak
} = require('docx');

const NAVY = "0F172A", BLUE = "1D4ED8", GREY = "64748B", LINE = "CBD5E1", LIGHT = "F1F5F9";
const CW = 9360;

const border = { style: BorderStyle.SINGLE, size: 1, color: LINE };
const borders = { top: border, bottom: border, left: border, right: border };

function h1(t){return new Paragraph({heading:HeadingLevel.HEADING_1,children:[new TextRun(t)]});}
function h2(t){return new Paragraph({heading:HeadingLevel.HEADING_2,children:[new TextRun(t)]});}
function p(text,o={}){return new Paragraph({spacing:{after:o.after??120,before:o.before??0},
  children:[new TextRun({text,size:o.size??22,color:o.color??"1E293B",bold:!!o.bold,italics:!!o.italics})]});}
function bullet(text){return new Paragraph({numbering:{reference:"bullets",level:0},spacing:{after:60},
  children:[new TextRun({text,size:22,color:"1E293B"})]});}
function cell(text,{w,head=false,fill,bold=false,color,align}={}) {
  return new TableCell({borders,width:{size:w,type:WidthType.DXA},
    shading:{fill:fill??(head?NAVY:"FFFFFF"),type:ShadingType.CLEAR},
    margins:{top:90,bottom:90,left:130,right:130},verticalAlign:VerticalAlign.CENTER,
    children:(Array.isArray(text)?text:[text]).map(t=>new Paragraph({
      alignment:align??AlignmentType.LEFT,spacing:{after:0},
      children:[new TextRun({text:t,size:head?20:21,bold:head||bold,color:head?"FFFFFF":(color??"1E293B")})]}))});
}

const entityRows = [
  ["Proprietorship","GST Certificate / UDYAM Certificate / Shop & Establishment Certificate / Trade License / FSSAI License (if applicable)\nRent Proof — Rent Agreement / Electricity Bill / Lease Deed / Property Tax receipt"],
  ["Partnership Firm","Business Registration (BR) document\nBoard / Authorisation (BO) document\nRent Proof — Rent Agreement / Electricity Bill / Lease Deed / Property Tax receipt"],
  ["LLP / Private Limited / Public Limited","Certificate of Incorporation (COI)\nMemorandum of Association (MOA)\nArticles of Association (AOA)\nBoard / Authorisation (BO) document\nRent Proof — Rent Agreement / Electricity Bill / Lease Deed / Property Tax receipt"],
  ["Trust","Trust Deed\nBoard / Authorisation (BO) document\nRent Proof — Rent Agreement / Electricity Bill / Lease Deed / Property Tax receipt"],
];
function entityTable(){
  const rows=[new TableRow({tableHeader:true,children:[
    cell("Entity Type",{w:2700,head:true}),cell("Mandatory Documents",{w:6660,head:true})]})];
  entityRows.forEach(([e,d],i)=>{const fill=i%2?LIGHT:"FFFFFF";
    rows.push(new TableRow({children:[cell(e,{w:2700,bold:true,color:NAVY,fill}),cell(d.split("\n"),{w:6660,fill})]}));});
  return new Table({width:{size:CW,type:WidthType.DXA},columnWidths:[2700,6660],rows});
}

const flagRows = [
  ["1","Email verification","Email must be verified (or match the registered merchant email).","All"],
  ["2","Phone verification","Phone must be verified (or match the registered merchant phone).","All"],
  ["3","Business PAN status","PAN must be present and validated as VALID via Digio.","All"],
  ["4","GSTIN verified","GSTIN must be present and verified via Digio.","All"],
  ["5","GST status Active","GST registration status must be ACTIVE.","All"],
  ["6","KYC (Signatory 1) verified","Authorised Signatory 1 KYC status must be VERIFIED.","All"],
  ["7","KYC (Signatory 1) locked","Authorised Signatory 1 KYC must be locked (completed & frozen).","All"],
  ["8","Bank account verified","Bank verification status must be VERIFIED (not In Review / Pending).","All"],
  ["9","GST return compliance","At least 80% of GST returns filed in the last 12 months. Skipped for Proprietorship.","Non-Proprietorship"],
  ["10","PEP screening","Neither signatory may be flagged as a Politically Exposed Person (when PEP screening is enabled).","All"],
  ["11","PAN ↔ GSTIN match","Business PAN must match the PAN embedded in the GSTIN (positions 3–12). Mode: strict / loose / skip.","All"],
  ["12","PAN name ↔ Business name","Name on the Business PAN must match the registered business name. Skipped for Proprietorship.","Non-Proprietorship"],
];
function flagTable(){
  const c=[560,2350,4650,1800];
  const rows=[new TableRow({tableHeader:true,children:[
    cell("#",{w:c[0],head:true,align:AlignmentType.CENTER}),
    cell("Check",{w:c[1],head:true}),
    cell("Requirement to pass (else the application is flagged)",{w:c[2],head:true}),
    cell("Applies to",{w:c[3],head:true})]})];
  flagRows.forEach((r,i)=>{const fill=i%2?LIGHT:"FFFFFF";
    rows.push(new TableRow({children:[
      cell(r[0],{w:c[0],fill,bold:true,color:BLUE,align:AlignmentType.CENTER}),
      cell(r[1],{w:c[1],fill,bold:true,color:NAVY}),
      cell(r[2],{w:c[2],fill}),
      cell(r[3],{w:c[3],fill,color:GREY})]}));});
  return new Table({width:{size:CW,type:WidthType.DXA},columnWidths:c,rows});
}

const today=new Date().toLocaleDateString('en-GB',{day:'2-digit',month:'long',year:'numeric'});

const doc=new Document({
  creator:"iMoney Pay Private Limited",
  title:"Merchant Onboarding — Document & Verification Reference",
  styles:{default:{document:{run:{font:"Arial",size:22}}},
    paragraphStyles:[
      {id:"Heading1",name:"Heading 1",basedOn:"Normal",next:"Normal",quickFormat:true,
        run:{size:28,bold:true,color:NAVY,font:"Arial"},
        paragraph:{spacing:{before:300,after:160},outlineLevel:0,
          border:{bottom:{style:BorderStyle.SINGLE,size:6,color:BLUE,space:6}}}},
      {id:"Heading2",name:"Heading 2",basedOn:"Normal",next:"Normal",quickFormat:true,
        run:{size:24,bold:true,color:BLUE,font:"Arial"},
        paragraph:{spacing:{before:200,after:100},outlineLevel:1}},
    ]},
  numbering:{config:[{reference:"bullets",levels:[{level:0,format:LevelFormat.BULLET,text:"•",
    alignment:AlignmentType.LEFT,style:{paragraph:{indent:{left:560,hanging:280}}}}]}]},
  sections:[{
    properties:{page:{size:{width:12240,height:15840},margin:{top:1440,right:1440,bottom:1440,left:1440}}},
    headers:{default:new Header({children:[new Paragraph({alignment:AlignmentType.RIGHT,spacing:{after:0},
      children:[new TextRun({text:"iMoney Pay Private Limited · Confidential",size:16,color:GREY})]})]})},
    footers:{default:new Footer({children:[new Paragraph({alignment:AlignmentType.CENTER,children:[
      new TextRun({text:"Merchant Onboarding Compliance Reference   —   Page ",size:16,color:GREY}),
      new TextRun({children:[PageNumber.CURRENT],size:16,color:GREY}),
      new TextRun({text:" of ",size:16,color:GREY}),
      new TextRun({children:[PageNumber.TOTAL_PAGES],size:16,color:GREY})]})]})},
    children:[
      new Paragraph({spacing:{before:1200,after:0},alignment:AlignmentType.CENTER,
        children:[new TextRun({text:"MERCHANT ONBOARDING",size:44,bold:true,color:NAVY})]}),
      new Paragraph({alignment:AlignmentType.CENTER,spacing:{after:200},
        children:[new TextRun({text:"Document & Verification Reference",size:30,bold:true,color:BLUE})]}),
      new Paragraph({alignment:AlignmentType.CENTER,spacing:{after:60},
        children:[new TextRun({text:"Prepared for the Compliance Team",size:22,italics:true,color:GREY})]}),
      new Paragraph({alignment:AlignmentType.CENTER,spacing:{after:40},
        children:[new TextRun({text:"iMoney Pay Private Limited",size:22,bold:true,color:"1E293B"})]}),
      new Paragraph({alignment:AlignmentType.CENTER,spacing:{after:200},
        children:[new TextRun({text:"Date of issue: "+today,size:20,color:GREY})]}),
      new Paragraph({spacing:{before:200,after:200},alignment:AlignmentType.CENTER,
        border:{top:{style:BorderStyle.SINGLE,size:6,color:LINE,space:6}},children:[new TextRun("")]}),
      p("This document summarises (A) the documents required from a merchant for each entity type, "+
        "(B) the additional declarations attached automatically by the system, and (C) the automated "+
        "verification checks that flag an application for manual review before it can be pushed to the Payment Gateway. "+
        "It is intended as a reference for the compliance and review teams.",{italics:true,color:GREY,after:0}),
      new Paragraph({children:[new PageBreak()]}),

      h1("A.  Required Documents by Entity Type"),
      p("The mandatory document set varies with the merchant’s legal constitution. The table below lists what each entity type must provide during onboarding."),
      entityTable(),
      h2("Additional documents — applied automatically by the system"),
      p("Regardless of entity type, the following are added by the platform when the relevant condition is met:"),
      bullet("GST Declaration — if the merchant does not provide GST information, a signed GST Declaration (consent) is captured and auto-attached as the GST document."),
      bullet("Merchant Terms (Annexure B) — the standard merchant terms are accepted by the merchant and auto-attached as the Annexure B document for every application."),
      new Paragraph({children:[new PageBreak()]}),

      h1("B.  Automated Verification & Flagging"),
      p("When a merchant submits the application (and at the point of pushing to the Payment Gateway), "+
        "the system runs the checks below. If every check passes, the application is eligible to be pushed. "+
        "If any check fails, the application is marked “flagged” and held for manual compliance review — "+
        "the exact failing reason(s) are recorded against the application."),
      flagTable(),
      new Paragraph({spacing:{before:200},children:[
        new TextRun({text:"Note: ",bold:true,size:21,color:NAVY}),
        new TextRun({text:"Checks #9 and #12 are skipped automatically for Proprietorship merchants. "+
          "Checks #10 (PEP) and #11 (PAN↔GSTIN) are governed by configurable settings, so their strictness "+
          "can be adjusted by an administrator.",size:21,color:"1E293B"})]}),
      h2("How a flag appears to reviewers"),
      bullet("Each flagged application stores a human-readable reason string listing every failed check (e.g. “Bank not verified | PAN does not match GSTIN’s embedded PAN”)."),
      bullet("A decrypted snapshot of the key field values is recorded alongside the reason to aid the reviewer."),
      bullet("Flag status and reason are visible to staff in the Merchants list and on the application detail screen."),
      new Paragraph({spacing:{before:280},alignment:AlignmentType.CENTER,
        border:{top:{style:BorderStyle.SINGLE,size:6,color:LINE,space:6}},
        children:[new TextRun({text:"—  End of document  —",size:18,italics:true,color:GREY})]}),
    ]
  }]
});

Packer.toBuffer(doc).then(buf=>{fs.writeFileSync("Merchant_Onboarding_Compliance_Reference.docx",buf);console.log("written",buf.length,"bytes");});
